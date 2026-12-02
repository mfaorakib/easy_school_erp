<?php

namespace Modules\Fees\Services;

use App\Models\User;
use App\Notifications\FeePaymentReceived;
use App\Notifications\PaymentConfirmedForGuardian;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Access\Enums\Role;
use Modules\Accounting\Services\AccountingService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Foundation\Services\SettingService;
use Modules\Foundation\Support\IdPattern;

/**
 * Fee assignment, balance computation, discount adjustment and collection.
 *
 * Money model (per assignment):
 *   net      = master.amount − assignment-level discounts
 *   settled  = Σ(payment.amount + payment.discount)   // discount settles principal
 *   due      = max(0, net − settled)
 *   fine_due = master fine if due > 0 and past due date, less fines already collected on this assignment
 *   status   = settled ≤ 0 → unpaid | due ≤ 0 → paid | else partial
 */
class FeeService
{
    private const DEFAULT_RECEIPT_FORMAT = 'RCT-{YYYY}-{SEQ:5}';

    public function __construct(
        private readonly SettingService $settings,
        private readonly AccountingService $accounting,
    ) {}

    /** Assign a fee master to every live student of its class (or a section). */
    public function assignToClass(FeeMaster $master, ?int $sectionId = null): int
    {
        $records = StudentRecord::live()
            ->when($master->class_id, fn ($q) => $q->where('class_id', $master->class_id))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->get();

        $count = 0;
        foreach ($records as $record) {
            $created = FeeAssignment::firstOrCreate(
                ['fee_master_id' => $master->id, 'student_id' => $record->student_id],
                ['academic_year_id' => $master->academic_year_id, 'status' => 'unpaid'],
            )->wasRecentlyCreated;

            $count += $created ? 1 : 0;
        }

        return $count;
    }

    public function assignToStudent(FeeMaster $master, int $studentId): FeeAssignment
    {
        return FeeAssignment::firstOrCreate(
            ['fee_master_id' => $master->id, 'student_id' => $studentId],
            ['academic_year_id' => $master->academic_year_id, 'status' => 'unpaid'],
        );
    }

    /** @return array{amount:float,discount:float,net:float,settled:float,paid:float,due:float,fine_due:float,status:string} */
    public function balance(FeeAssignment $assignment, ?\DateTimeInterface $on = null): array
    {
        $on ??= now();
        $assignment->loadMissing(['master', 'discounts', 'payments']);
        // A master soft-deleted before the delete guard existed leaves its
        // assignments orphaned. Fall back to the trashed row so the amount is
        // still real — a missing master must never silently read as due = 0,
        // and must never 500 the collect page either.
        $master = $assignment->master
            ?? FeeMaster::withTrashed()->find($assignment->fee_master_id);

        // A carried-forward balance owes the student's own figure, not the shared "Previous dues" fee's
        // placeholder amount. Every other assignment has no override and uses its fee's amount, as before.
        $amount = (float) ($assignment->amount_override ?? $master->amount ?? 0);
        $discount = $assignment->discounts->sum(fn ($d) => $d->resolve($amount));
        $net = max(0, round($amount - $discount, 2));

        $paid = (float) $assignment->payments->sum('amount');
        $payDiscount = (float) $assignment->payments->sum('discount');
        $fineCollected = (float) $assignment->payments->sum('fine');
        $refunded = (float) $assignment->payments->sum('refunded_amount');

        // A fine is an EXTRA charge that was never part of `settled` (only
        // `amount` + `discount` pay down tuition). A refund is therefore
        // applied to the collected-fine bucket FIRST, and only the portion of
        // the refund that exceeds all collected fines reduces the tuition
        // actually settled. Without this, refunding a fine wrongly re-bills
        // already-paid tuition, and a large refund could push `due` above
        // `net`. `principalRefunded` is clamped ≥ 0 so it can't underflow.
        $principalRefunded = max(0, round($refunded - $fineCollected, 2));
        $settled = round($paid + $payDiscount - $principalRefunded, 2);
        $due = max(0, round($net - $settled, 2));

        // The fine is a one-off charge on the assignment, not on each payment.
        // The collect screen pre-fills its fine box with this figure, so a fine
        // that was already collected on an earlier instalment must come off it
        // or every further instalment is fined again.
        $fineOwed = $due > 0 && $master ? $master->fineFor($on) : 0.0;
        $fineDue = max(0.0, round($fineOwed - $fineCollected, 2));

        // Check "fully settled" BEFORE "nothing paid" — a 100% waiver (net 0)
        // owes nothing and must read as paid, not stuck on unpaid.
        $status = $due <= 0 ? 'paid' : ($settled <= 0 ? 'unpaid' : 'partial');

        return compact('amount', 'discount', 'net', 'settled', 'paid', 'due', 'fineDue', 'status');
    }

    /**
     * Attach a discount/scholarship/waiver to one student's fee assignment,
     * with a mandatory reason and the approving user — this is the piece that
     * was previously missing entirely (FeeDiscount existed but nothing ever
     * applied one to a student). Re-attaching the same discount just updates
     * the reason/approver rather than duplicating the pivot row.
     */
    public function attachDiscount(FeeAssignment $assignment, FeeDiscount $discount, string $reason, User $approver): void
    {
        $assignment->discounts()->syncWithoutDetaching([
            $discount->id => ['reason' => $reason, 'applied_by' => $approver->id, 'applied_at' => now()],
        ]);

        $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);
    }

    public function detachDiscount(FeeAssignment $assignment, FeeDiscount $discount): void
    {
        $assignment->discounts()->detach($discount->id);
        $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);
    }

    /**
     * Collect a payment against an assignment and refresh its status. Used by
     * both the admin manual-collection screen and, via FeePaymentIntentService,
     * a confirmed online gateway payment — one code path, one receipt scheme,
     * regardless of who or what triggered it.
     */
    public function collect(FeeAssignment $assignment, array $data): FeePayment
    {
        return DB::transaction(function () use ($assignment, $data) {
            // Double-submit guard (a double-clicked Save, or a retried POST):
            // an identical payment — same assignment, amount and date, and the
            // same non-empty reference — recorded within the last minute is
            // almost certainly the same collection arriving twice, so return
            // the original receipt instead of billing the student again.
            // Mirrors Payroll's isPaid() guard against double salary payment.
            $duplicate = $this->findRecentDuplicate($assignment, $data);
            if ($duplicate) {
                return $duplicate;
            }

            $payment = $assignment->payments()->create([
                'receipt_no' => $this->generateReceiptNo(),
                'amount' => $data['amount'] ?? 0,
                'fine' => $data['fine'] ?? 0,
                'discount' => $data['discount'] ?? 0,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'received_by' => $data['received_by'] ?? Auth::id(),
            ]);

            $this->accounting->postFromSource(
                'fees',
                $payment->id,
                'income',
                'Tuition Fees',
                (float) $payment->amount + (float) $payment->fine,
                $payment->paid_on,
                'Fee payment — receipt '.$payment->receipt_no,
            );

            $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);

            $recipients = User::role([Role::SuperAdmin->value, Role::Admin->value, Role::Accountant->value])->get();
            Notification::send($recipients, new FeePaymentReceived($payment));

            $student = $assignment->student()->with('guardian.user', 'user')->first();
            $payerUsers = collect([$student?->user, $student?->guardian?->user])->filter()->unique('id');
            if ($payerUsers->isNotEmpty()) {
                Notification::send($payerUsers, new PaymentConfirmedForGuardian($payment));
            }

            return $payment;
        });
    }

    /**
     * An identical payment against the same assignment recorded moments ago.
     * Only treats it as a repeat when the amount, paid-on date and reference
     * all match, so two genuinely separate instalments of the same size are
     * still recorded separately as long as they carry different references —
     * or are more than a minute apart.
     */
    private function findRecentDuplicate(FeeAssignment $assignment, array $data): ?FeePayment
    {
        $reference = trim((string) ($data['reference'] ?? ''));
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $paidOn = $data['paid_on'] ?? now()->toDateString();

        return $assignment->payments()
            ->where('amount', $amount)
            ->whereDate('paid_on', $paidOn)
            ->when(
                $reference !== '',
                fn ($q) => $q->where('reference', $reference),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('reference')->orWhere('reference', '')),
            )
            ->where('created_at', '>=', now()->subMinute())
            ->latest('id')
            ->first();
    }

    /**
     * Refund part or all of an already-collected payment — never edits or
     * deletes the payment itself (its receipt must always show what was
     * really collected), just accumulates refunded_amount and posts a linked
     * accounting adjustment (an income reduction) against the original
     * collection entry, then refreshes the assignment's status/due.
     */
    public function refund(FeePayment $payment, float $amount, string $reason): void
    {
        if ($amount <= 0) {
            throw new \RuntimeException('Refund amount must be greater than zero.');
        }

        DB::transaction(function () use ($payment, $amount, $reason) {
            // The refundable check belongs INSIDE the transaction, on a locked
            // row: read outside it, two concurrent refunds could both see the
            // full refundable amount and together refund more than was paid.
            $locked = FeePayment::lockForUpdate()->findOrFail($payment->getKey());
            $refundable = $locked->refundableAmount();

            if ($amount > $refundable) {
                throw new \RuntimeException("Refund amount must be between 0.01 and {$refundable}.");
            }

            $locked->increment('refunded_amount', $amount);
            $payment->refresh();

            $original = $this->accounting->transactionFor('fees', $payment->id);
            if ($original) {
                $this->accounting->postAdjustment($original, $amount, $reason);
            }

            $assignment = $payment->assignment;
            $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);
        });
    }

    /** The next formatted receipt number, per the admin-configurable pattern (same IdPattern used for admission unique IDs). */
    public function generateReceiptNo(): string
    {
        $pattern = $this->settings->get('fees.receipt_format', self::DEFAULT_RECEIPT_FORMAT);
        // Count trashed rows too — a soft-deleted payment still holds its
        // receipt_no under the UNIQUE index, so excluding them would recompute
        // an already-taken number and 500 on the next collect (mirrors
        // StudentFineService's withTrashed() approach).
        $seq = FeePayment::withTrashed()->whereNotNull('receipt_no')->count() + 1;

        return IdPattern::format($pattern, (int) date('Y'), $seq);
    }

    /** Prefix of the code on the fee type that marks a "Previous dues" fee (carry-{from}-{to}). */
    public const CARRY_TYPE_PREFIX = 'carry-';

    /**
     * What each student still owes from one year, ready to be carried into the next.
     *
     * Read across years (the from-year is usually not the active one), so the fee and its discounts are
     * loaded with the year filter off - balance() would otherwise read them as missing and call the fee 0.
     * A balance that was itself carried INTO the from-year is an ordinary fee there, so it is carried on
     * again as part of the total: a debt keeps following the student until it is paid.
     *
     * @return array<int, float> student_id => amount still due (only students who owe something)
     */
    public function carryDues(int $fromYearId): array
    {
        return FeeAssignment::allYears()
            ->where('academic_year_id', $fromYearId)
            ->where('status', '!=', 'paid')
            ->with([
                'master' => fn ($q) => $q->allYears()->withTrashed(),
                'discounts' => fn ($q) => $q->withoutGlobalScope(\App\Core\Scopes\AcademicYearScope::class),
                'payments',
            ])
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => round($group->sum(fn ($a) => $this->balance($a)['due']), 2))
            ->filter(fn ($due) => $due > 0)
            ->all();
    }

    /**
     * Carry each student's unpaid balance from one year into another as a REAL fee in the new year:
     * one shared "Previous dues" fee per (from, to) pair, and one assignment per student carrying that
     * student's own amount (`amount_override`). From then on it is collected, receipted, discounted,
     * voided, refunded and reminded exactly like any other fee - there is no second ledger.
     *
     * Safe to run again: a student already carried is updated in place, EXCEPT once money has been
     * collected against that balance, when it is left alone (the cashier's figures must not move under
     * them) and not counted. Returns how many students were carried.
     */
    public function carryForwardUnpaid(int $fromYearId, int $toYearId): int
    {
        if ($fromYearId === $toYearId) {
            throw new \InvalidArgumentException('A year cannot be carried forward into itself.');
        }

        $dues = $this->carryDues($fromYearId);
        if ($dues === []) {
            return 0;
        }

        return DB::transaction(function () use ($dues, $fromYearId, $toYearId) {
            $master = $this->previousDuesFee($fromYearId, $toYearId);
            $count = 0;

            foreach ($dues as $studentId => $due) {
                $assignment = FeeAssignment::allYears()->withTrashed()
                    ->where('fee_master_id', $master->id)->where('student_id', $studentId)->first();

                if ($assignment && FeePayment::withTrashed()->where('fee_assignment_id', $assignment->id)->exists()) {
                    continue;
                }

                if ($assignment) {
                    if ($assignment->trashed()) {
                        $assignment->restore();
                    }
                    $assignment->update(['amount_override' => $due, 'status' => 'unpaid']);
                } else {
                    $assignment = FeeAssignment::create([
                        'fee_master_id' => $master->id, 'student_id' => $studentId,
                        'academic_year_id' => $toYearId, 'status' => 'unpaid', 'amount_override' => $due,
                    ]);
                }

                $row = FeeCarryForward::allYears()->withTrashed()
                    ->where('student_id', $studentId)->where('academic_year_id', $toYearId)->where('from_year_id', $fromYearId)->first();
                $attrs = [
                    'fee_assignment_id' => $assignment->id, 'amount' => $due, 'paid' => 0,
                    'note' => 'Carried forward unpaid balance',
                ];

                if ($row) {
                    $row->trashed() ? $row->restore() : null;
                    $row->update($attrs);
                } else {
                    FeeCarryForward::create($attrs + ['student_id' => $studentId, 'from_year_id' => $fromYearId, 'academic_year_id' => $toYearId]);
                }

                $count++;
            }

            return $count;
        });
    }

    /**
     * The shared "Previous dues" fee for carrying $fromYearId into $toYearId, created on first use.
     * It lives in the NEW year (that is where it is collected), has no class (any student) and a placeholder
     * amount of 0 - each student's real figure is on their assignment. Found again by its type code, never
     * by a translated name, so a change of interface language cannot make a second copy.
     */
    private function previousDuesFee(int $fromYearId, int $toYearId): FeeMaster
    {
        $code = self::CARRY_TYPE_PREFIX.$fromYearId.'-'.$toYearId;

        $type = \Modules\Fees\Models\FeeType::allYears()->withTrashed()->where('code', $code)->first();
        if ($type) {
            $type->trashed() ? $type->restore() : null;
            $master = FeeMaster::allYears()->withTrashed()->where('fee_type_id', $type->id)->first();
            if ($master) {
                $master->trashed() ? $master->restore() : null;

                return $master;
            }
        }

        $fromTitle = \Modules\Foundation\Models\AcademicYear::query()->whereKey($fromYearId)->value('title') ?? (string) $fromYearId;
        $label = __('fr.previous_dues').' — '.$fromTitle;

        $group = \Modules\Fees\Models\FeeGroup::create(['name' => $label, 'is_active' => true, 'academic_year_id' => $toYearId]);
        $type ??= \Modules\Fees\Models\FeeType::create(['name' => $label, 'code' => $code, 'is_active' => true, 'academic_year_id' => $toYearId]);

        $days = (int) $this->settings->get('fees.carry_forward_due_days', 60);

        return FeeMaster::create([
            'fee_group_id' => $group->id, 'fee_type_id' => $type->id, 'class_id' => null, 'amount' => 0,
            'due_date' => now()->addDays(max(0, $days))->toDateString(), 'fine_type' => 'none', 'fine_value' => 0,
            'academic_year_id' => $toYearId,
        ]);
    }

    /** All fee assignments for a student in the active year, with balances. */
    public function studentLedger(int $studentId): array
    {
        return $this->ledgersFor([$studentId])[$studentId] ?? [];
    }

    /**
     * Same ledger as studentLedger(), for many students in ONE query instead
     * of one query per student — used by the fee-collect search results
     * "due" worklist column, which previously called studentLedger() per
     * row (N+1: a 50-student class search meant 50+ queries). Reuses the
     * exact same balance() math per assignment so the totals can never
     * drift from what the single-student ledger view shows.
     *
     * @param  array<int>  $studentIds
     * @return array<int, array<int, array{assignment: FeeAssignment, balance: array}>> keyed by student_id
     */
    public function ledgersFor(array $studentIds): array
    {
        if (empty($studentIds)) {
            return [];
        }

        return FeeAssignment::whereIn('student_id', $studentIds)
            ->with(['master.group', 'master.type', 'discounts', 'payments'])
            ->get()
            ->groupBy('student_id')
            ->map(fn ($assignments) => $assignments
                ->map(fn ($a) => ['assignment' => $a, 'balance' => $this->balance($a)])
                ->all())
            ->all();
    }

    /** Total outstanding due for many students in ONE query — see ledgersFor(). */
    public function totalDueFor(array $studentIds): array
    {
        $ledgers = $this->ledgersFor($studentIds);

        return array_map(
            fn ($ledger) => collect($ledger)->sum(fn ($row) => $row['balance']['due']),
            $ledgers,
        );
    }
}
