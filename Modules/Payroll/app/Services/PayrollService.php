<?php

namespace Modules\Payroll\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Services\AccountingService;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipItem;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryComponent;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Models\StaffSalary;

/**
 * Payroll engine.
 *
 * A salary template resolves to: basic + Σ earning components − Σ deduction
 * components (a component is a fixed amount or a percent of basic). Generating
 * payroll for a month snapshots that resolution into a payslip + its line items,
 * so later edits to the template never rewrite history. One payslip per
 * (staff, period); an existing payslip is never overwritten (paid ones stay safe).
 */
class PayrollService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly SalaryAdvanceService $advances,
        private readonly ExtraPayService $extraPay,
    ) {}

    /** Resolve a template's money totals. @return array{basic:float, earnings:float, deductions:float, gross:float, net:float, items:array} */
    public function templateTotals(SalaryTemplate $template): array
    {
        return $this->totalsFor((float) $template->basic_salary, $template->components);
    }

    /**
     * The same resolution for a basic salary and a set of components that need not
     * be saved yet — so a form can ask "what would the net pay be if ...?" before
     * it commits (QA P-1: deductions larger than the pay gave a negative net).
     *
     * @param  iterable<SalaryComponent>  $components
     * @return array{basic:float, earnings:float, deductions:float, gross:float, net:float, items:array}
     */
    public function totalsFor(float $basic, iterable $components): array
    {
        $earnings = 0.0;
        $deductions = 0.0;
        $items = [];

        foreach ($components as $component) {
            $amount = $component->resolve($basic);
            $items[] = ['name' => $component->name, 'type' => $component->type, 'amount' => $amount];
            if ($component->type === 'earning') {
                $earnings += $amount;
            } else {
                $deductions += $amount;
            }
        }

        $gross = round($basic + $earnings, 2);

        return [
            'basic' => round($basic, 2),
            'earnings' => round($earnings, 2),
            'deductions' => round($deductions, 2),
            'gross' => $gross,
            'net' => round($gross - $deductions, 2),
            'items' => $items,
        ];
    }

    /**
     * Assign (or re-assign) a template to a staff member.
     *
     * One assignment row per staff member for good (the unique index ignores both
     * the trash and the academic year), so an assignment that was removed, or made
     * in an earlier session, is brought back and re-pointed instead of colliding
     * with itself.
     */
    public function assignTemplate(int $staffId, int $templateId): StaffSalary
    {
        $assignment = StaffSalary::allYears()->withTrashed()->where('staff_id', $staffId)->first();

        if (! $assignment) {
            return StaffSalary::create([
                'staff_id' => $staffId,
                'salary_template_id' => $templateId,
                'academic_year_id' => Context::academicYearId(),
            ]);
        }

        if ($assignment->trashed()) {
            $assignment->restore();
        }

        $assignment->update(['salary_template_id' => $templateId, 'academic_year_id' => Context::academicYearId()]);

        return $assignment;
    }

    /**
     * Generate a payslip for one staff member for a period (YYYY-MM) from their
     * assigned template. Returns null if they have no template or a payslip for
     * that period already exists.
     */
    public function generateFor(int $staffId, string $period): ?Payslip
    {
        $assignment = StaffSalary::where('staff_id', $staffId)->with('template.components')->first();
        if (! $assignment || ! $assignment->template) {
            return null;
        }
        // withTrashed(): a soft-deleted payslip still occupies the (staff_id,
        // period) UNIQUE index slot, so a non-trashed exists() would say "not
        // there", attempt create(), and 500 on the unique index. Treat a
        // trashed payslip as already-existing (no-op) instead of crashing.
        if (Payslip::allYears()->withTrashed()->where('staff_id', $staffId)->where('period', $period)->exists()) {
            return null;
        }

        $totals = $this->templateTotals($assignment->template);
        if ($totals['net'] < 0) {
            return null;
        }

        // Extra-duty pay (exam duty, proxy classes, notebook checks ...) still pending for this month rides on the
        // payslip as earning lines, so gross, net and the advance recovery are all measured on the real total.
        $extras = $this->extraPay->pendingForMonth($staffId, $period);
        $extraLines = $this->extraPay->linesFor($extras);
        $extraTotal = round((float) array_sum(array_column($extraLines, 'amount')), 2);
        $gross = round($totals['gross'] + $extraTotal, 2);
        $net = round($totals['net'] + $extraTotal, 2);

        $advanceDeduction = $this->advances->calculateDeduction($staffId, $net);

        return DB::transaction(function () use ($staffId, $period, $assignment, $totals, $advanceDeduction, $extras, $extraLines, $gross, $net) {
            $payslip = Payslip::create([
                'staff_id' => $staffId,
                'salary_template_id' => $assignment->salary_template_id,
                'period' => $period,
                'basic_salary' => $totals['basic'],
                'gross_earnings' => $gross,
                'total_deductions' => $totals['deductions'],
                'net_pay' => $net,
                'advance_deduction' => $advanceDeduction,
                'status' => Payslip::STATUS_GENERATED,
                'generated_by' => Auth::id(),
            ]);

            // The basic pay is itself the first earning line.
            $payslip->items()->create(['name' => 'Basic Salary', 'type' => 'earning', 'amount' => $totals['basic']]);
            foreach ($totals['items'] as $item) {
                $payslip->items()->create($item);
            }
            foreach ($extraLines as $line) {
                $payslip->items()->create($line);
            }
            $this->extraPay->linkToPayslip($extras->pluck('id'), $payslip->id);

            return $payslip;
        });
    }

    /**
     * Generate payslips for a period and say what happened to everyone who was
     * not given one (QA M-8: "0 payslip(s) generated" gave no reason).
     *
     * Same result as calling generateFor() once per staff member, but in a fixed
     * handful of queries instead of ~5-8 PER staff member — at a few hundred staff
     * that was several thousand queries in one request; this is effectively 6
     * queries total plus two bulk inserts, regardless of headcount.
     *
     * A staff member's salary comes from the template assigned to them. The basic
     * salary typed on the staff form is NOT used unless $includeUntemplated is set,
     * in which case staff with no template but a recorded basic salary are paid
     * that basic and nothing else.
     *
     * @return array{created:int, already:int, already_trashed:int, no_template:int, negative:int, from_basic:int}
     */
    public function generateReport(string $period, bool $includeUntemplated = false): array
    {
        $assignments = StaffSalary::with('template.components')->get();

        // staff_id => [template_id, totals]
        $candidates = [];
        $negative = 0;
        $negativeIds = [];
        foreach ($assignments->filter(fn ($a) => $a->template) as $assignment) {
            $totals = $this->templateTotals($assignment->template);
            // A template that nets below zero (set up before it was refused) pays nobody.
            if ($totals['net'] < 0) {
                $negative++;
                $negativeIds[] = $assignment->staff_id;

                continue;
            }
            $candidates[$assignment->staff_id] = ['template_id' => $assignment->salary_template_id, 'totals' => $totals];
        }

        // Active staff nobody gave a usable template to.
        $untemplated = Staff::where('is_active', true)
            ->whereNotIn('id', array_merge(array_keys($candidates), $negativeIds))
            ->get(['id', 'basic_salary']);

        $fromBasic = 0;
        if ($includeUntemplated) {
            foreach ($untemplated->where('basic_salary', '>', 0) as $staff) {
                $basic = round((float) $staff->basic_salary, 2);
                $candidates[$staff->id] = ['template_id' => null, 'totals' => [
                    'basic' => $basic, 'earnings' => 0.0, 'deductions' => 0.0, 'gross' => $basic, 'net' => $basic, 'items' => [],
                ]];
                $fromBasic++;
            }
        }
        $noTemplate = $untemplated->count() - $fromBasic;

        $report = ['created' => 0, 'already' => 0, 'already_trashed' => 0, 'no_template' => $noTemplate, 'negative' => $negative, 'from_basic' => 0];
        if ($candidates === []) {
            return $report;
        }

        // withTrashed() + every year: a soft-deleted payslip (or one stamped in
        // another session) still occupies the (staff_id, period) UNIQUE index slot.
        $existing = Payslip::allYears()->withTrashed()->where('period', $period)
            ->whereIn('staff_id', array_keys($candidates))->get(['staff_id', 'deleted_at']);
        $report['already'] = $existing->count();
        $report['already_trashed'] = $existing->whereNotNull('deleted_at')->count();

        $toGenerate = array_diff_key($candidates, $existing->pluck('staff_id')->flip()->all());
        if ($toGenerate === []) {
            return $report;
        }

        // One SUM query for everyone (via a single grouped query) instead of one per staff.
        $outstandingByStaff = SalaryAdvance::outstanding()
            ->whereIn('staff_id', array_keys($toGenerate))
            ->selectRaw('staff_id, SUM(amount - recovered_amount) as total')
            ->groupBy('staff_id')
            ->pluck('total', 'staff_id');

        // Extra-duty pay still pending for the month, for everyone at once (one query): it rides on the payslip.
        [$monthFrom, $monthTo] = $this->extraPay->monthRange($period);
        $extrasByStaff = StaffExtraPayment::pending()->whereIn('staff_id', array_keys($toGenerate))
            ->between($monthFrom, $monthTo)->orderBy('pay_date')->orderBy('id')->get()->groupBy('staff_id');

        $yearId = Context::academicYearId();
        $generatedBy = Auth::id();
        $now = now();

        $report['created'] = DB::transaction(function () use ($toGenerate, $period, $outstandingByStaff, $extrasByStaff, $yearId, $generatedBy, $now) {
            $payslipRows = [];
            $itemsByStaff = [];

            foreach ($toGenerate as $staffId => $candidate) {
                $totals = $candidate['totals'];

                $extras = $extrasByStaff[$staffId] ?? null;
                $extraLines = $extras ? $this->extraPay->linesFor($extras) : [];
                $extraTotal = round((float) array_sum(array_column($extraLines, 'amount')), 2);
                $gross = round($totals['gross'] + $extraTotal, 2);
                $net = round($totals['net'] + $extraTotal, 2);

                $outstanding = round((float) ($outstandingByStaff[$staffId] ?? 0), 2);
                $advanceDeduction = round(min($outstanding, $net), 2);

                $payslipRows[] = [
                    'staff_id' => $staffId,
                    'salary_template_id' => $candidate['template_id'],
                    'period' => $period,
                    'basic_salary' => $totals['basic'],
                    'gross_earnings' => $gross,
                    'total_deductions' => $totals['deductions'],
                    'net_pay' => $net,
                    'advance_deduction' => $advanceDeduction,
                    'status' => Payslip::STATUS_GENERATED,
                    'generated_by' => $generatedBy,
                    'academic_year_id' => $yearId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // Keyed by staff_id (unique per this batch, since each staff
                // gets at most one payslip per period) so the items can be
                // matched back up to the payslip id each insert() returns.
                $itemsByStaff[$staffId] = [
                    ['name' => 'Basic Salary', 'type' => 'earning', 'amount' => $totals['basic']],
                    ...$totals['items'],
                    ...$extraLines,
                ];
            }

            Payslip::insert($payslipRows);

            // insertGetId() isn't available for a multi-row insert, so the
            // newly-created payslip ids are read back by (staff_id, period)
            // — unique per this batch — rather than assuming a contiguous
            // auto-increment range (unsafe under concurrent inserts).
            $newPayslipIds = Payslip::where('period', $period)
                ->whereIn('staff_id', array_keys($itemsByStaff))
                ->pluck('id', 'staff_id');

            $itemRows = [];
            foreach ($itemsByStaff as $staffId => $items) {
                $payslipId = $newPayslipIds[$staffId] ?? null;
                if (! $payslipId) {
                    continue;
                }
                foreach ($items as $item) {
                    $itemRows[] = [
                        'payslip_id' => $payslipId,
                        'name' => $item['name'],
                        'type' => $item['type'],
                        'amount' => $item['amount'],
                        'extra_kind' => $item['extra_kind'] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (! empty($itemRows)) {
                PayslipItem::insert($itemRows);
            }

            // The extra-duty rows that went onto a payslip now belong to it.
            foreach ($extrasByStaff as $staffId => $extras) {
                if ($payslipId = ($newPayslipIds[$staffId] ?? null)) {
                    $this->extraPay->linkToPayslip($extras->pluck('id'), $payslipId);
                }
            }

            return count($payslipRows);
        });

        $report['from_basic'] = count(array_filter($toGenerate, fn ($c) => $c['template_id'] === null));

        return $report;
    }

    /** Number of payslips created — see generateReport() for the full account. */
    public function generateBatch(string $period, bool $includeUntemplated = false): int
    {
        return $this->generateReport($period, $includeUntemplated)['created'];
    }

    /**
     * Pay a payslip. A payment made by bank takes the money out of that bank
     * account, so it is refused when the account cannot cover it (QA A-1) — the
     * check lives in AccountingService::postFromSource(), and since everything
     * here is one transaction the refusal leaves the payslip unpaid and the
     * advance recovery uncommitted.
     */
    public function markPaid(Payslip $payslip, string $method = 'cash', ?string $date = null, ?int $bankAccountId = null): Payslip
    {
        if ($payslip->isPaid()) {
            return $payslip;
        }

        // Whole thing is atomic: the advance recovery, the paid status, and the
        // accounting expense must all commit together or not at all — otherwise
        // a mid-way failure could leave a recovery committed with no matching
        // expense (or vice-versa), and the paid-guard would block any retry.
        return DB::transaction(function () use ($payslip, $method, $date, $bankAccountId) {
            // Reconcile the advance deduction to the outstanding balance AS OF
            // NOW — not the amount snapshotted at generation. Between generation
            // and payment, other payslips may already have recovered part of
            // the advance; the stale snapshot would over-withhold (docking the
            // staff more than is actually recovered, the difference vanishing
            // from both their pay and the posted expense). commitDeduction()
            // caps each allocation at the real outstanding, so advance_deduction
            // must equal what will actually be recovered for payableAmount() —
            // net_pay − advance_deduction — to be correct.
            $actualDeduction = $this->advances->calculateDeduction($payslip->staff_id, (float) $payslip->net_pay);

            $payslip->update([
                'status' => Payslip::STATUS_PAID,
                'payment_method' => $method,
                'bank_account_id' => $method === 'bank' ? $bankAccountId : null,
                'paid_on' => $date ?? now()->toDateString(),
                'advance_deduction' => $actualDeduction,
            ]);

            // Commit the advance recovery FIRST — postFromSource below must post
            // only what's actually being paid out this time (net pay minus
            // whatever is being recovered), never the full net pay, or the
            // advanced portion would be counted as an expense twice.
            $this->advances->commitDeduction($payslip);

            // The extra-duty pay that rode on this payslip is paid with it (one expense, below, covers it all).
            $this->extraPay->markPaidWithPayslip($payslip);

            $this->accounting->postFromSource(
                'payroll',
                $payslip->id,
                'expense',
                'Salaries',
                $payslip->payableAmount(),
                $payslip->paid_on,
                'Salary payment — payslip #'.$payslip->id.' ('.$payslip->period.')',
                $method === 'bank' ? $bankAccountId : null,
            );

            return $payslip;
        });
    }

    /**
     * Mark several generated payslips paid in one go — same period/method/
     * bank account for all of them (a school running one bank-transfer or
     * cash-disbursement batch for a payroll period). Skips anything already
     * paid or not in the given id list; returns how many were actually paid.
     *
     * All or nothing: if the bank account cannot cover the whole batch the
     * refusal rolls back every payment already made in it.
     */
    public function bulkMarkPaid(array $payslipIds, string $method, ?int $bankAccountId = null, ?string $date = null): int
    {
        return DB::transaction(function () use ($payslipIds, $method, $bankAccountId, $date) {
            $payslips = Payslip::whereIn('id', $payslipIds)
                ->where('status', Payslip::STATUS_GENERATED)
                ->get();

            foreach ($payslips as $payslip) {
                $this->markPaid($payslip, $method, $date, $bankAccountId);
            }

            return $payslips->count();
        });
    }

    /** Bank-paid payslips for a period, with the staff's bank details — the printable "hand this to the bank" list. */
    public function bankAdviceList(string $period): Collection
    {
        return Payslip::period($period)
            ->where('payment_method', 'bank')
            ->with(['staff', 'bankAccount'])
            ->orderBy('id')
            ->get();
    }

    /** @return array{count:int, gross:float, deductions:float, net:float, paid:float, unpaid:float} */
    public function summary(string $period): array
    {
        $slips = Payslip::period($period)->get();

        return [
            'count' => $slips->count(),
            'gross' => round((float) $slips->sum('gross_earnings'), 2),
            'deductions' => round((float) $slips->sum('total_deductions'), 2),
            'net' => round((float) $slips->sum('net_pay'), 2),
            'paid' => round((float) $slips->where('status', 'paid')->sum('net_pay'), 2),
            'unpaid' => round((float) $slips->where('status', 'generated')->sum('net_pay'), 2),
        ];
    }
}
