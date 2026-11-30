<?php

namespace Modules\Payroll\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Services\AccountingService;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\StaffSalary;

/**
 * A salary advance is money paid to a staff member early, recovered from a
 * later payslip. Approving one is treated as disbursing it immediately (real
 * cash leaving the school right then) — it posts to Accounting as an expense
 * at that moment. Recovery later reduces what actually gets posted when the
 * recovering payslip is paid (see PayrollService::markPaid()), so the two
 * postings together equal the true total ever paid out — never double-counted.
 */
class SalaryAdvanceService
{
    public function __construct(private readonly AccountingService $accounting) {}

    /**
     * The most a staff member can owe the school in advances at any one time:
     * one month's net pay (their salary template's net, else their recorded
     * basic salary). Null when nothing is known about their pay, in which
     * case there is nothing to measure an advance against.
     *
     * Without a ceiling a 99,999,999,999 advance was approved, and recovery
     * then took the whole net pay of every payslip afterwards.
     */
    public function limitFor(int $staffId): ?float
    {
        $assignment = StaffSalary::where('staff_id', $staffId)->with('template.components')->first();

        if ($assignment?->template) {
            // Resolved here rather than injected: PayrollService depends on this class.
            return max(0.0, app(PayrollService::class)->templateTotals($assignment->template)['net']);
        }

        $basic = (float) Staff::find($staffId)?->basic_salary;

        return $basic > 0 ? $basic : null;
    }

    /** @throws ValidationException when `$amount` plus what is already owed is over the staff member's limit. */
    public function assertWithinLimit(int $staffId, float $amount): void
    {
        $limit = $this->limitFor($staffId);
        if ($limit === null) {
            return;
        }

        $owed = $this->outstandingFor($staffId);

        if (round($amount + $owed, 2) > round($limit, 2)) {
            throw ValidationException::withMessages([
                'amount' => "An advance cannot be more than one month's net pay (".number_format($limit, 2).')'
                    .($owed > 0 ? ', including the '.number_format($owed, 2).' still owed' : '').'.',
            ]);
        }
    }

    public function request(int $staffId, float $amount, ?string $reason = null): SalaryAdvance
    {
        $this->assertWithinLimit($staffId, $amount);

        return SalaryAdvance::create([
            'staff_id' => $staffId,
            'amount' => $amount,
            'reason' => $reason,
            'status' => SalaryAdvance::STATUS_PENDING,
            'requested_at' => now()->toDateString(),
        ]);
    }

    public function review(SalaryAdvance $advance, string $status, ?string $note = null): SalaryAdvance
    {
        // Re-checked at approval: a request made before the limit existed, or
        // while other advances were still owed, can be over it by now.
        if ($status === SalaryAdvance::STATUS_APPROVED) {
            $this->assertWithinLimit($advance->staff_id, (float) $advance->amount);
        }

        $advance->update([
            'status' => $status,
            'review_note' => $note,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        if ($status === SalaryAdvance::STATUS_APPROVED) {
            $this->accounting->postFromSource(
                'salary_advance',
                $advance->id,
                'expense',
                'Salary Advance',
                (float) $advance->amount,
                now()->toDateString(),
                'Salary advance — '.$advance->staff->full_name,
            );
        }

        return $advance;
    }

    /** Total still owed back to the school across all of this staff member's approved advances. */
    public function outstandingFor(int $staffId): float
    {
        return round(
            (float) SalaryAdvance::outstanding()->where('staff_id', $staffId)
                ->get()->sum(fn ($a) => $a->outstandingAmount()),
            2,
        );
    }

    /** How much of a new payslip's net pay should be withheld to recover outstanding advances. Computed only — does not touch any advance record yet. */
    public function calculateDeduction(int $staffId, float $netPay): float
    {
        return round(min($this->outstandingFor($staffId), $netPay), 2);
    }

    /**
     * Actually allocate a payslip's already-computed advance_deduction against
     * the staff member's outstanding advances, oldest first — call this ONLY
     * when the payslip is actually being paid, never at generation time.
     */
    public function commitDeduction(Payslip $payslip): void
    {
        $remaining = (float) $payslip->advance_deduction;
        if ($remaining <= 0) {
            return;
        }

        $advances = SalaryAdvance::outstanding()
            ->where('staff_id', $payslip->staff_id)
            ->orderBy('requested_at')
            ->get();

        foreach ($advances as $advance) {
            if ($remaining <= 0) {
                break;
            }

            $apply = min($advance->outstandingAmount(), $remaining);
            $advance->increment('recovered_amount', $apply);
            $remaining -= $apply;
        }
    }
}
