<?php

namespace Modules\Fees\Services;

use App\Models\User;
use App\Notifications\FeePaymentReceived;
use App\Notifications\PaymentConfirmedForGuardian;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Access\Enums\Role;
use Modules\Access\Support\ActivityLogger;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Services\AccountingService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Support\PaymentChannel;
use Modules\Foundation\Services\SettingService;
use Modules\Foundation\Support\IdPattern;

/**
 * Fee assignment, balance computation, discount adjustment and collection.
 *
 * Money model (per assignment):
 *   net      = master.amount − assignment-level discounts
 *   settled  = Σ(payment.amount + payment.discount)   // discount settles principal
 *   due      = max(0, net − settled)
 *   fine_due = automatic late fine (only while Fee rules → "Automatic late fines" is ON) if due > 0 and past
 *              due date, less fines already collected on this assignment; always 0 while the switch is off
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
            $count += $this->assignOnce($master, (int) $record->student_id)['created'] ? 1 : 0;
        }

        return $count;
    }

    public function assignToStudent(FeeMaster $master, int $studentId): FeeAssignment
    {
        return $this->assignOnce($master, $studentId)['assignment'];
    }

    /**
     * One assignment per (fee, student). An assignment that was "unassigned"
     * (soft deleted) still holds the unique index, so assigning again brings it
     * back instead of colliding with it (which used to be a 500).
     *
     * @return array{assignment: FeeAssignment, created: bool}
     */
    private function assignOnce(FeeMaster $master, int $studentId): array
    {
        $existing = FeeAssignment::allYears()->withTrashed()
            ->where('fee_master_id', $master->id)->where('student_id', $studentId)->first();

        if ($existing) {
            $wasTrashed = $existing->trashed();
            if ($wasTrashed) {
                $existing->restore();
            }

            return ['assignment' => $existing, 'created' => $wasTrashed];
        }

        return [
            'assignment' => FeeAssignment::create([
                'fee_master_id' => $master->id, 'student_id' => $studentId,
                'academic_year_id' => $master->academic_year_id, 'status' => 'unpaid',
            ]),
            'created' => true,
        ];
    }

    /** @return array{amount:float,discount:float,net:float,settled:float,paid:float,due:float,fine_due:float,status:string} */
    public function balance(FeeAssignment $assignment, ?\DateTimeInterface $on = null): array
    {
        $on ??= now();

        // FeeMaster and FeeDiscount are year-scoped: while another year is active, a PAST
        // year's assignment finds neither when they are lazy-loaded (the fee read as 0).
        // So for such an assignment, load whatever the caller has NOT already loaded across
        // years. Relations the caller eager-loaded (the student profile does, with `type`) are
        // trusted and kept, so there is no extra query and no overwritten data.
        $activeYear = \App\Core\Support\Context::academicYearId();
        if ($assignment->academic_year_id && $activeYear && (int) $assignment->academic_year_id !== (int) $activeYear) {
            if (! $assignment->relationLoaded('master')) {
                $assignment->setRelation('master', FeeMaster::allYears()->withTrashed()->with('type')->find($assignment->fee_master_id));
            }
            if (! $assignment->relationLoaded('discounts')) {
                $assignment->setRelation('discounts', $assignment->discounts()->withoutGlobalScope(\App\Core\Scopes\AcademicYearScope::class)->get());
            }
        }

        $assignment->loadMissing(['master', 'discounts', 'payments']);
        // A master soft-deleted before the delete guard existed leaves its
        // assignments orphaned. Fall back to the trashed row so the amount is
        // still real — a missing master must never silently read as due = 0,
        // and must never 500 the collect page either.
        $master = $assignment->master
            ?? FeeMaster::allYears()->withTrashed()->find($assignment->fee_master_id);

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
     * with a mandatory reason, an optional free-text reference (who recommended
     * it) and the approving user — this is the piece that was previously
     * missing entirely (FeeDiscount existed but nothing ever applied one to a
     * student). Re-attaching the same discount just updates the
     * reason/reference/approver rather than duplicating the pivot row.
     *
     * The pivot has no model, so the audit trail is written here explicitly.
     */
    public function attachDiscount(FeeAssignment $assignment, FeeDiscount $discount, string $reason, User $approver, ?string $reference = null): void
    {
        $reference = $this->cleanReference($reference);

        $assignment->discounts()->syncWithoutDetaching([
            $discount->id => ['reason' => $reason, 'reference_name' => $reference, 'applied_by' => $approver->id, 'applied_at' => now()],
        ]);

        $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);

        ActivityLogger::log(
            'fee_assignment.discount_applied',
            "Applied discount \"{$discount->name}\" to a student's fee (#{$assignment->id}).",
            $assignment,
            ['fee_discount_id' => $discount->id, 'student_id' => $assignment->student_id, 'reason' => $reason, 'reference_name' => $reference],
        );
    }

    public function detachDiscount(FeeAssignment $assignment, FeeDiscount $discount): void
    {
        $assignment->discounts()->detach($discount->id);
        $assignment->update(['status' => $this->balance($assignment->fresh())['status']]);

        ActivityLogger::log(
            'fee_assignment.discount_removed',
            "Removed discount \"{$discount->name}\" from a student's fee (#{$assignment->id}).",
            $assignment,
            ['fee_discount_id' => $discount->id, 'student_id' => $assignment->student_id],
        );
    }

    /** The free-text "who recommended it" note: trimmed, empty = none, capped at the column size. */
    private function cleanReference(?string $reference): ?string
    {
        $reference = trim((string) $reference);

        return $reference === '' ? null : mb_substr($reference, 0, 150);
    }

    /**
     * Collect a payment against an assignment and refresh its status. Used by
     * both the admin manual-collection screen and, via FeePaymentIntentService,
     * a confirmed online gateway payment — one code path, one receipt scheme,
     * regardless of who or what triggered it.
     *
     * Double-submit protection (QA F-1): the collect form carries a one-off
     * `idempotency_key` token. The SAME token arriving twice (a double-clicked
     * Save, a re-posted page) returns the original payment; a second, genuine
     * instalment of the same size on the same day comes with a fresh token and
     * is recorded as its own receipt. Without a token nothing is collapsed.
     */
    public function collect(FeeAssignment $assignment, array $data): FeePayment
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        $key = $key !== '' ? mb_substr($key, 0, 64) : null;

        if ($key !== null && ($seen = FeePayment::withTrashed()->where('idempotency_key', $key)->first())) {
            return $seen;
        }

        try {
            return $this->record($assignment, $data, $key);
        } catch (UniqueConstraintViolationException $e) {
            // Two simultaneous posts of the same token: the loser reads the winner's row.
            if ($key !== null && ($seen = FeePayment::withTrashed()->where('idempotency_key', $key)->first())) {
                return $seen;
            }

            throw $e;
        }
    }

    private function record(FeeAssignment $assignment, array $data, ?string $key): FeePayment
    {
        return DB::transaction(function () use ($assignment, $data, $key) {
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
                'idempotency_key' => $key,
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

            $this->refreshStatus($assignment);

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

    /** Re-cache the assignment's unpaid/partial/paid status from its live payments. */
    public function refreshStatus(FeeAssignment $assignment): void
    {
        $fresh = FeeAssignment::allYears()->withTrashed()->find($assignment->getKey());
        if ($fresh) {
            $fresh->update(['status' => $this->balance($fresh)['status']]);
        }
    }

    /**
     * Void a payment: it leaves the ledger (so the fee is owed again) and the
     * income it posted leaves the books, but the row stays — in the trash, with
     * the reason — so the history is still there and Restore can re-apply it.
     * The ledger/books side effects live in FeePayment's model events (so a bulk
     * action or a restore from the trash behaves exactly like this call); a
     * payment that was (partly) refunded cannot be voided — the refund is already
     * its correction and voiding on top would count the money twice.
     */
    public function voidPayment(FeePayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $payment->forceFill(['void_reason' => mb_substr($reason, 0, 255)])->save();
            $payment->delete();
        });
    }

    /** Model-event hook: a payment was voided — take its income out of the books and re-open the fee. */
    public function onPaymentVoided(FeePayment $payment): void
    {
        AccountTransaction::allYears()
            ->where('source_module', 'fees')->where('source_id', $payment->id)->get()
            ->each->delete();

        $this->refreshStatusById((int) $payment->fee_assignment_id);
    }

    /** Model-event hook (before restore): a voided payment may only come back if it would not overpay the fee. */
    public function assertPaymentRestorable(FeePayment $payment): void
    {
        $assignment = FeeAssignment::allYears()->find($payment->fee_assignment_id);
        if (! $assignment) {
            throw PaymentChannel::inUse(__('a4.restore_assignment_gone'));
        }

        $due = (float) $this->balance($assignment)['due'];
        if (round((float) $payment->amount + (float) $payment->discount, 2) > $due + 0.001) {
            throw PaymentChannel::inUse(__('a4.restore_overpays', ['due' => number_format($due, 2)]));
        }
    }

    /** Model-event hook (after restore): the payment counts again — re-post its income. */
    public function onPaymentRestored(FeePayment $payment): void
    {
        $txns = AccountTransaction::allYears()->onlyTrashed()
            ->where('source_module', 'fees')->where('source_id', $payment->id)->get();

        if ($txns->isNotEmpty()) {
            $txns->each->restore();
        } else {
            $this->accounting->postFromSource(
                'fees', $payment->id, 'income', 'Tuition Fees',
                (float) $payment->amount + (float) $payment->fine,
                $payment->paid_on->toDateString(),
                'Fee payment — receipt '.$payment->receipt_no,
            );
        }

        $this->refreshStatusById((int) $payment->fee_assignment_id);
    }

    private function refreshStatusById(int $assignmentId): void
    {
        if ($assignment = FeeAssignment::allYears()->find($assignmentId)) {
            $this->refreshStatus($assignment);
        }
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
        // StudentFineService's withTrashed() approach). A payment that was
        // deleted for good lowers the count, so step past any number in use.
        $seq = FeePayment::withTrashed()->whereNotNull('receipt_no')->count() + 1;

        do {
            $no = IdPattern::format($pattern, (int) date('Y'), $seq++);
        } while (FeePayment::withTrashed()->where('receipt_no', $no)->exists());

        return $no;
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
