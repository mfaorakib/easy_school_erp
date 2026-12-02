<?php

namespace Modules\Payroll\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Services\AccountingService;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipItem;
use Modules\Payroll\Models\StaffExtraPayment;

/**
 * Extra-duty pay ("honorarium"): money a staff member earns on top of salary.
 *
 * Sources (an attended exam duty, a proxy class taken, a notebook check) each raise AT MOST ONE row, at the rate
 * in force that day — a rate of 0 raises nothing. A row then travels one of two ways:
 *
 *  - into the payslip of its month: payroll generation turns the staff member's pending rows into one earning line
 *    per kind ("Exam duty × 3"); paying the payslip marks them paid. Deleting the payslip hands them back.
 *  - or is paid on its own ("pay now"): posted to Accounting as an expense, status paid, never in a payslip.
 *
 * A row that was already paid is never silently undone when its source disappears — it is flagged for a human.
 */
class ExtraPayService
{
    public function __construct(
        private readonly ExtraPayRates $rates,
        private readonly AccountingService $accounting,
        private readonly SalaryAdvanceService $advances,
    ) {}

    public function rates(): ExtraPayRates
    {
        return $this->rates;
    }

    // ------------------------------------------------------------- creating

    /**
     * A hand-entered row. The amount is quantity × rate (the rate falls back to the rate card); it can be typed
     * over, but only with a reason.
     *
     * @param  array{staff_id:int, pay_date:string, kind:string, description?:?string, quantity?:float|int|string, rate?:float|int|string|null, amount?:float|int|string|null, override_reason?:?string}  $data
     */
    public function create(array $data): StaffExtraPayment
    {
        $quantity = round((float) ($data['quantity'] ?? 1), 2);
        $rate = isset($data['rate']) && $data['rate'] !== '' ? round((float) $data['rate'], 2) : $this->rates->rateFor($data['kind']);
        $computed = round($quantity * $rate, 2);

        // Where there is a rate, typing a different amount is an override and needs a reason. Where there is none
        // (a bonus), the typed amount simply IS the amount.
        $typed = isset($data['amount']) && $data['amount'] !== '' ? round((float) $data['amount'], 2) : null;
        $overridden = $typed !== null && $computed > 0 && abs($typed - $computed) > 0.004;
        $amount = $overridden || ($typed !== null && $computed <= 0) ? $typed : $computed;

        $this->assertAmount($amount);
        if ($overridden && blank($data['override_reason'] ?? null)) {
            throw ValidationException::withMessages(['override_reason' => __('p8.override_needs_reason')]);
        }

        return StaffExtraPayment::create([
            'staff_id' => $data['staff_id'],
            'pay_date' => $data['pay_date'],
            'kind' => $data['kind'],
            'description' => $data['description'] ?? null,
            'quantity' => $quantity,
            'rate' => $rate,
            'amount' => $amount,
            'amount_overridden' => $overridden,
            'override_reason' => $overridden ? $data['override_reason'] : null,
            'status' => StaffExtraPayment::STATUS_PENDING,
            'recorded_by' => Auth::id(),
        ]);
    }

    /** Edit a row that is still pending; the amount follows quantity × rate unless typed over (with a reason). @param array<string, mixed> $data */
    public function update(StaffExtraPayment $extra, array $data): StaffExtraPayment
    {
        if (! $extra->isEditable()) {
            throw ValidationException::withMessages(['status' => __('p8.only_pending_editable')]);
        }

        $quantity = round((float) ($data['quantity'] ?? $extra->quantity), 2);
        $rate = round((float) ($data['rate'] ?? $extra->rate), 2);
        $computed = round($quantity * $rate, 2);

        // Where there is a rate, typing a different amount is an override and needs a reason. Where there is none
        // (a bonus), the typed amount simply IS the amount.
        $typed = isset($data['amount']) && $data['amount'] !== '' ? round((float) $data['amount'], 2) : null;
        $overridden = $typed !== null && $computed > 0 && abs($typed - $computed) > 0.004;
        $amount = $overridden || ($typed !== null && $computed <= 0) ? $typed : $computed;

        $this->assertAmount($amount);
        if ($overridden && blank($data['override_reason'] ?? null)) {
            throw ValidationException::withMessages(['override_reason' => __('p8.override_needs_reason')]);
        }

        $extra->update([
            'staff_id' => $extra->source_id ? $extra->staff_id : ($data['staff_id'] ?? $extra->staff_id),
            'pay_date' => $data['pay_date'] ?? $extra->pay_date,
            'kind' => $extra->source_id ? $extra->kind : ($data['kind'] ?? $extra->kind),
            'description' => $data['description'] ?? $extra->description,
            'quantity' => $quantity,
            'rate' => $rate,
            'amount' => $amount,
            'amount_overridden' => $overridden,
            'override_reason' => $overridden ? ($data['override_reason'] ?? null) : null,
        ]);

        return $extra;
    }

    /** A payable amount: more than nothing, and one the stored column can hold. @throws ValidationException */
    private function assertAmount(float $amount): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('p8.amount_zero')]);
        }
        if ($amount > 9999999.99) {
            throw ValidationException::withMessages(['amount' => __('p8.amount_too_big')]);
        }
    }

    // ---------------------------------------------------- from a source row

    /** An exam duty that was attended earns the shift rate for its role. @param  Model&object  $duty */
    public function fromExamDuty(Model $duty, bool $revive = true): ?StaffExtraPayment
    {
        if ($duty->status !== 'attended') {
            return null;
        }

        $room = $duty->classroom?->room_no;

        return $this->fromSource(
            $duty,
            StaffExtraPayment::KIND_EXAM_DUTY,
            (int) $duty->teacher_id,
            $duty->duty_date,
            1,
            $this->rates->rateFor(StaffExtraPayment::KIND_EXAM_DUTY, $duty->role),
            __('p8.desc_exam_duty', ['exam' => $duty->exam?->name ?? '#'.$duty->exam_id, 'room' => $room ?: __('p8.post_row')]),
            revive: $revive,
        );
    }

    /** A proxy class that was taken earns the per-period rate, for the substitute. @param  Model&object  $proxy */
    public function fromProxyClass(Model $proxy, bool $revive = true): ?StaffExtraPayment
    {
        if ($proxy->status !== 'taken' || ! $proxy->substitute_teacher_id) {
            return null;
        }

        return $this->fromSource(
            $proxy,
            StaffExtraPayment::KIND_PROXY_CLASS,
            (int) $proxy->substitute_teacher_id,
            $proxy->date,
            1,
            $this->rates->rateFor(StaffExtraPayment::KIND_PROXY_CLASS),
            __('p8.desc_proxy_class', ['date' => Carbon::parse($proxy->date)->format('d M Y')]),
            revive: $revive,
        );
    }

    /** A notebook check that was recorded earns the per-check rate, or the per-notebook rate times the count. @param  Model&object  $check */
    public function fromNotebookCheck(Model $check, bool $revive = true): ?StaffExtraPayment
    {
        if (! $check->teacher_id) {
            return null;
        }

        $quantity = $this->rates->notebookBasis() === ExtraPayRates::BASIS_STUDENT ? (float) ($check->checked_count ?? 0) : 1.0;

        return $this->fromSource(
            $check,
            StaffExtraPayment::KIND_NOTEBOOK_CHECK,
            (int) $check->teacher_id,
            $check->check_date,
            $quantity,
            $this->rates->rateFor(StaffExtraPayment::KIND_NOTEBOOK_CHECK),
            __('p8.desc_notebook_check', ['n' => (int) ($check->checked_count ?? 0), 'date' => Carbon::parse($check->check_date)->format('d M Y')]),
            refreshPending: true,
            revive: $revive,
        );
    }

    /**
     * Raise the one pending row for a source — idempotent: saving the same source again returns the row it already
     * has (never a second one, never a changed rate). A source whose row was cancelled and has come back to life
     * (the duty was re-marked attended; $revive is false for a mere re-save, so a payment an admin cancelled by hand
     * stays cancelled) reopens that same row at today's rate. A zero rate or quantity raises nothing.
     */
    private function fromSource(Model $source, string $kind, int $staffId, mixed $date, float $quantity, float $rate, string $description, bool $refreshPending = false, bool $revive = true): ?StaffExtraPayment
    {
        $existing = StaffExtraPayment::withTrashed()
            ->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->first();

        if ($existing && $refreshPending && $existing->isPending() && ! $existing->trashed()) {
            // A source whose size can be corrected (a notebook check's count): while the pay is still pending it follows
            // the correction, at the rate it was raised at. Nothing left to pay for cancels it.
            if ($quantity <= 0) {
                $this->cancel($existing, __('p8.reason_source_emptied'));

                return $existing->refresh();
            }
            if (abs((float) $existing->quantity - $quantity) > 0.004 || $existing->staff_id !== $staffId) {
                $existing->update([
                    'staff_id' => $staffId,
                    'pay_date' => $date,
                    'quantity' => $quantity,
                    'amount' => round($quantity * (float) $existing->rate, 2),
                    'description' => $description,
                ]);
            }

            return $existing;
        }

        if ($existing) {
            if ($revive && $existing->status === StaffExtraPayment::STATUS_CANCELLED && ! $existing->trashed() && $rate > 0 && $quantity > 0) {
                $existing->update([
                    'staff_id' => $staffId,
                    'pay_date' => $date,
                    'quantity' => $quantity,
                    'rate' => $rate,
                    'amount' => round($quantity * $rate, 2),
                    'description' => $description,
                    'status' => StaffExtraPayment::STATUS_PENDING,
                    'cancel_reason' => null,
                    'flag_note' => null,
                ]);
            }

            return $existing;
        }

        if ($rate <= 0 || $quantity <= 0) {
            return null;
        }

        try {
            return StaffExtraPayment::create([
                'staff_id' => $staffId,
                'pay_date' => $date,
                'kind' => $kind,
                'description' => $description,
                'quantity' => $quantity,
                'rate' => $rate,
                'amount' => round($quantity * $rate, 2),
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'status' => StaffExtraPayment::STATUS_PENDING,
                'recorded_by' => Auth::id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two saves raced for the same source: the other one won.
            return StaffExtraPayment::withTrashed()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->first();
        }
    }

    // ------------------------------------------------------------ cancelling

    /**
     * The source (a duty, a proxy class, a notebook check) was cancelled, un-marked or deleted: take its pending
     * pay away. One that is already paid stays — and is flagged so a person looks at it.
     */
    public function cancelForSource(Model $source, string $reason): ?StaffExtraPayment
    {
        $extra = StaffExtraPayment::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->first();

        if (! $extra || $extra->isCancelled()) {
            return $extra;
        }

        if ($extra->isPaid()) {
            if (blank($extra->flag_note)) {
                $extra->update(['flag_note' => mb_substr(__('p8.flag_source_gone', ['reason' => $reason]), 0, 255)]);
            }

            return $extra;
        }

        $this->cancel($extra, $reason);

        return $extra->refresh();
    }

    /** Cancel a row that has not been paid (pending, or sitting in an unpaid payslip — which is rebuilt without it). @throws ValidationException */
    public function cancel(StaffExtraPayment $extra, ?string $reason = null): StaffExtraPayment
    {
        if ($extra->isPaid()) {
            throw ValidationException::withMessages(['status' => __('p8.cannot_cancel_paid')]);
        }

        DB::transaction(function () use ($extra, $reason) {
            $payslipId = $extra->status === StaffExtraPayment::STATUS_IN_PAYSLIP ? $extra->payslip_id : null;

            $extra->update([
                'status' => StaffExtraPayment::STATUS_CANCELLED,
                'payslip_id' => null,
                'cancel_reason' => $reason ? mb_substr($reason, 0, 255) : null,
            ]);

            if ($payslipId && ($slip = Payslip::allYears()->withTrashed()->find($payslipId))) {
                $this->rebuildLines($slip);
            }
        });

        return $extra;
    }

    // ---------------------------------------------------------------- paying

    /**
     * Pay one row on its own, now. Posted to Accounting as an expense exactly like a salary payment, refused when the
     * bank account cannot cover it (the whole thing is one transaction, so a refusal leaves the row pending).
     *
     * @throws ValidationException
     */
    public function payNow(StaffExtraPayment $extra, string $method = 'cash', ?int $bankAccountId = null, ?string $date = null): StaffExtraPayment
    {
        return DB::transaction(function () use ($extra, $method, $bankAccountId, $date) {
            $row = StaffExtraPayment::lockForUpdate()->find($extra->id);

            if (! $row || ! $row->isPending()) {
                throw ValidationException::withMessages(['status' => __('p8.only_pending_payable')]);
            }

            $bankId = $method === 'bank' ? $bankAccountId : null;
            $paidOn = $date ?: now()->toDateString();

            $row->update([
                'status' => StaffExtraPayment::STATUS_PAID,
                'paid_on' => $paidOn,
                'method' => $method,
                'bank_account_id' => $bankId,
                'payslip_id' => null,
            ]);

            $this->accounting->postFromSource(
                'staff_extra_payment',
                $row->id,
                'expense',
                'Salaries',
                (float) $row->amount,
                $paidOn,
                'Extra duty pay — '.($row->staff?->full_name ?? '#'.$row->staff_id).' ('.$row->kind.')',
                $bankId,
            );

            return $row;
        });
    }

    // ------------------------------------------------------------- payslips

    /** @return array{0:string, 1:string} first and last day of a 'YYYY-MM' period */
    public function monthRange(string $period): array
    {
        $start = Carbon::createFromFormat('!Y-m', $period)->startOfMonth();

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    /** The staff member's pending rows dated in that month — what payroll generation will pay. @return Collection<int, StaffExtraPayment> */
    public function pendingForMonth(int $staffId, string $period): Collection
    {
        [$from, $to] = $this->monthRange($period);

        return StaffExtraPayment::pending()->forStaff($staffId)->between($from, $to)->orderBy('pay_date')->orderBy('id')->get();
    }

    /**
     * One earning line per kind ("Exam duty × 3"), the quantity in the name. A bonus / "other" counts its entries.
     *
     * @param  iterable<StaffExtraPayment>  $extras
     * @return list<array{name:string, type:string, amount:float, extra_kind:string}>
     */
    public function linesFor(iterable $extras): array
    {
        $lines = [];

        foreach (collect($extras)->groupBy('kind') as $kind => $rows) {
            $isCount = in_array($kind, [StaffExtraPayment::KIND_BONUS, StaffExtraPayment::KIND_OTHER], true);
            $quantity = $isCount ? $rows->count() : (float) $rows->sum('quantity');

            $lines[] = [
                'name' => mb_substr(__('p8.line_'.$kind).' × '.$this->plain($quantity), 0, 150),
                'type' => 'earning',
                'amount' => round((float) $rows->sum('amount'), 2),
                'extra_kind' => (string) $kind,
            ];
        }

        return $lines;
    }

    /** Mark rows as sitting in a payslip. @param  iterable<int>  $ids */
    public function linkToPayslip(iterable $ids, int $payslipId): void
    {
        $ids = collect($ids)->all();
        if ($ids !== []) {
            StaffExtraPayment::whereIn('id', $ids)->where('status', StaffExtraPayment::STATUS_PENDING)
                ->update(['status' => StaffExtraPayment::STATUS_IN_PAYSLIP, 'payslip_id' => $payslipId]);
        }
    }

    /**
     * Put the staff member's pending rows of the payslip's month (or just the given ones) on an unpaid payslip, which
     * then carries them as earning lines and a bigger gross / net.
     *
     * @param  Collection<int, StaffExtraPayment>|null  $only
     * @return int how many rows were added
     *
     * @throws ValidationException when the payslip is already paid
     */
    public function addToPayslip(Payslip $payslip, ?Collection $only = null): int
    {
        return DB::transaction(function () use ($payslip, $only) {
            $slip = Payslip::allYears()->withTrashed()->lockForUpdate()->findOrFail($payslip->id);

            if ($slip->isPaid()) {
                throw ValidationException::withMessages(['payslip' => __('p8.payslip_already_paid')]);
            }

            $candidates = $only ?? $this->pendingForMonth($slip->staff_id, $slip->period);
            $ids = $candidates->filter(fn (StaffExtraPayment $e) => $e->staff_id === $slip->staff_id && $e->isPending())->pluck('id');

            if ($ids->isEmpty()) {
                return 0;
            }

            $this->linkToPayslip($ids, $slip->id);
            $this->rebuildLines($slip);

            return $ids->count();
        });
    }

    /** The payslip is going away (trashed or deleted): its extra lines come off and the rows go back to pending. */
    public function releaseFromPayslip(Payslip $payslip): void
    {
        DB::transaction(function () use ($payslip) {
            StaffExtraPayment::where('payslip_id', $payslip->id)->where('status', StaffExtraPayment::STATUS_IN_PAYSLIP)
                ->update(['status' => StaffExtraPayment::STATUS_PENDING, 'payslip_id' => null]);

            $this->rebuildLines($payslip);
        });
    }

    /** A payslip came back from the trash: whatever is pending for its month goes on it again (an unpaid one only). */
    public function reattachToPayslip(Payslip $payslip): void
    {
        if (! $payslip->isPaid()) {
            $this->addToPayslip($payslip);
        }
    }

    /** The payslip was paid: the rows riding on it are paid too, on the same day and by the same method. */
    public function markPaidWithPayslip(Payslip $payslip): void
    {
        StaffExtraPayment::where('payslip_id', $payslip->id)->where('status', StaffExtraPayment::STATUS_IN_PAYSLIP)->update([
            'status' => StaffExtraPayment::STATUS_PAID,
            'paid_on' => $payslip->paid_on,
            'method' => $payslip->payment_method,
            'bank_account_id' => $payslip->bank_account_id,
        ]);
    }

    /**
     * Rebuild the extra-duty lines of an unpaid payslip from the rows now linked to it, and move gross / net by the
     * difference (the advance recovery is re-measured against the new net pay, the same way payment re-measures it).
     */
    public function rebuildLines(Payslip $slip): void
    {
        $slip = Payslip::allYears()->withTrashed()->find($slip->id);
        if (! $slip || $slip->isPaid()) {
            return;
        }

        $old = PayslipItem::withTrashed()->where('payslip_id', $slip->id)->whereNotNull('extra_kind');
        $oldSum = round((float) (clone $old)->sum('amount'), 2);
        (clone $old)->forceDelete();

        $extras = StaffExtraPayment::where('payslip_id', $slip->id)->where('status', StaffExtraPayment::STATUS_IN_PAYSLIP)->get();
        $newSum = 0.0;
        foreach ($this->linesFor($extras) as $line) {
            PayslipItem::create(['payslip_id' => $slip->id] + $line);
            $newSum += $line['amount'];
        }
        $newSum = round($newSum, 2);

        if ($oldSum === $newSum) {
            return;
        }

        $gross = round((float) $slip->gross_earnings - $oldSum + $newSum, 2);
        $net = round((float) $slip->net_pay - $oldSum + $newSum, 2);

        $slip->update([
            'gross_earnings' => $gross,
            'net_pay' => $net,
            'advance_deduction' => $this->advances->calculateDeduction($slip->staff_id, max(0.0, $net)),
        ]);
    }

    // --------------------------------------------------------------- reading

    /**
     * What a staff member earned beyond salary, for their profile and the printed summary.
     *
     * Cancelled rows are left out. "awaiting" is everything not yet paid (pending + in a payslip).
     *
     * @return array{
     *   by_kind: array<string, array{count:int, quantity:float, total:float, pending:float, in_payslip:float, paid:float}>,
     *   totals: array{count:int, total:float, pending:float, in_payslip:float, paid:float, awaiting:float},
     *   flagged: int,
     *   recent: Collection<int, StaffExtraPayment>
     * }
     */
    public function summaryFor(int $staffId, $from = null, $to = null, int $recent = 10): array
    {
        $base = fn () => StaffExtraPayment::forStaff($staffId)->between($from, $to)
            ->where('status', '!=', StaffExtraPayment::STATUS_CANCELLED);

        $rows = $base()->selectRaw('kind, status, COUNT(*) as n, SUM(quantity) as qty, SUM(amount) as total')
            ->groupBy('kind', 'status')->get();

        $byKind = [];
        $totals = ['count' => 0, 'total' => 0.0, 'pending' => 0.0, 'in_payslip' => 0.0, 'paid' => 0.0, 'awaiting' => 0.0];

        foreach ($rows as $r) {
            $k = &$byKind[$r->kind];
            $k ??= ['count' => 0, 'quantity' => 0.0, 'total' => 0.0, 'pending' => 0.0, 'in_payslip' => 0.0, 'paid' => 0.0];

            $total = round((float) $r->total, 2);
            $k['count'] += (int) $r->n;
            $k['quantity'] = round($k['quantity'] + (float) $r->qty, 2);
            $k['total'] = round($k['total'] + $total, 2);
            $k[$r->status] = round(($k[$r->status] ?? 0.0) + $total, 2);
            unset($k);

            $totals['count'] += (int) $r->n;
            $totals['total'] = round($totals['total'] + $total, 2);
            $totals[$r->status] = round($totals[$r->status] + $total, 2);
        }
        $totals['awaiting'] = round($totals['pending'] + $totals['in_payslip'], 2);

        // Kinds in a stable order.
        $byKind = collect(StaffExtraPayment::KINDS)->filter(fn ($k) => isset($byKind[$k]))->mapWithKeys(fn ($k) => [$k => $byKind[$k]])->all();

        return [
            'by_kind' => $byKind,
            'totals' => $totals,
            'flagged' => $base()->whereNotNull('flag_note')->count(),
            'recent' => $base()->orderByDesc('pay_date')->orderByDesc('id')->limit(max(0, $recent))->get(),
        ];
    }

    /** 3 -> "3", 1.5 -> "1.5". */
    private function plain(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
