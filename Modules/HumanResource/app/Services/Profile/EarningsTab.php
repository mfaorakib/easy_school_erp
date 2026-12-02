<?php

namespace Modules\HumanResource\Services\Profile;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipItem;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\ExtraPayService;
use Modules\Timetable\Models\Classroom;

/**
 * "Earnings": everything a staff member was paid, as the payroll tables store it.
 *
 *  (a) SALARY       month by month from the payslips (gross / allowances / extra-duty lines / deductions /
 *                   advance recovery / net, status, paid date, method);
 *  (b) EXTRA WORK   exam duty, proxy classes, notebook checks, extra classes, overtime, bonuses
 *                   (ExtraPayService::summaryFor for the totals, the rows paginated underneath);
 *  (c) EXAM DUTY    the duty roster with what each duty paid;
 *  (d) ADVANCES     every salary advance, what has been recovered through payslips, what is still owed;
 *  (e) TOTAL RECEIVED — salary paid + extra work paid, with the advance shown separately.
 *
 * No figure is recomputed differently from PayrollService: a payslip's net pay is the stored net pay,
 * its advance recovery the stored recovery. The one thing that must not happen is counting money twice:
 * extra-duty pay that rode on a payslip is already INSIDE that payslip's net pay, so only extra pay that
 * was paid on its own (no payslip) is added on top, and an advance that was recovered from a payslip is
 * already inside the pay it was recovered from (the advance itself is shown, not added to the total).
 */
final class EarningsTab
{
    // ------------------------------------------------------------------ KPI strip

    /** @return array{last:?Payslip,advance_out:float,extra_awaiting:float} */
    public static function kpis(ProfileContext $ctx): array
    {
        return $ctx->remember('earnings_kpis', function () use ($ctx) {
            $id = $ctx->staff->id;
            $prev = now()->subMonthNoOverflow()->format('Y-m');

            // The newest payslip up to last month (a month with no payslip shows the one before it, labelled).
            $last = Payslip::allYears()->where('staff_id', $id)->where('period', '<=', $prev)
                ->orderByDesc('period')->first(['id', 'period', 'net_pay', 'advance_deduction', 'status', 'academic_year_id']);

            $outstanding = Tables::has('salary_advances')
                ? (float) SalaryAdvance::outstanding()->where('staff_id', $id)->selectRaw('COALESCE(SUM(amount - recovered_amount), 0) as o')->value('o')
                : 0.0;

            $awaiting = Tables::has('staff_extra_payments')
                ? (float) StaffExtraPayment::forStaff($id)
                    ->whereIn('status', [StaffExtraPayment::STATUS_PENDING, StaffExtraPayment::STATUS_IN_PAYSLIP])
                    ->sum('amount')
                : 0.0;

            return ['last' => $last, 'advance_out' => round($outstanding, 2), 'extra_awaiting' => round($awaiting, 2)];
        });
    }

    // ------------------------------------------------------------------ the tab

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $id = $ctx->staff->id;
        [$from, $to] = [$ctx->from(), $ctx->to()];
        $yearScope = fn ($q) => $ctx->yearId ? $q->where('academic_year_id', $ctx->yearId) : $q;

        $figures = self::figures($id, $yearScope, $from, $to);

        // The same total for "this calendar year so far" and "ever", so the selected period has context.
        $ytdFrom = now()->startOfYear()->toDateString();
        $ytd = self::receivedTotal($id, fn ($q) => $q->where('period', '>=', now()->format('Y').'-01'), $ytdFrom, null);
        $all = $ctx->isAllYears() ? $figures['received'] : self::receivedTotal($id, fn ($q) => $q, null, null);

        $extras = self::extraWork($ctx, $request, $id, $from, $to);

        return [
            'figures' => $figures,
            'ytd' => $ytd,
            'all' => $all,
            'salary' => self::salaryTable($ctx, $id, $yearScope),
            'extras' => $extras,
            'duty' => Tables::model(ExamDuty::class, 'exam_duties') ? self::examDuty($ctx, $request, $id, $from, $to) : null,
            'advances' => Tables::has('salary_advances') ? self::advances($ctx, $request, $id, $from, $to, $yearScope) : null,
        ];
    }

    // ------------------------------------------------------------------ the numbers

    /**
     * What was paid in a scope: payslips (via $payslipScope) and extra pay dated $from..$to.
     *
     * @param  Closure(Builder):Builder  $payslipScope
     * @return array<string,mixed>
     */
    public static function figures(int $staffId, Closure $payslipScope, ?string $from, ?string $to, ?string $advFrom = null, ?string $advTo = null): array
    {
        $slips = $payslipScope(Payslip::allYears()->where('staff_id', $staffId))
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid_n,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN basic_salary ELSE 0 END), 0) as paid_basic,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN gross_earnings ELSE 0 END), 0) as paid_gross,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN total_deductions ELSE 0 END), 0) as paid_ded,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN net_pay ELSE 0 END), 0) as paid_net,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN advance_deduction ELSE 0 END), 0) as paid_rec,
                COALESCE(SUM(CASE WHEN status <> 'paid' THEN 1 ELSE 0 END), 0) as open_n,
                COALESCE(SUM(CASE WHEN status <> 'paid' THEN net_pay ELSE 0 END), 0) as open_net
            ")->first();

        $extraLines = Tables::has('payslip_items')
            ? (float) PayslipItem::query()->whereNotNull('extra_kind')->where('type', 'earning')
                ->whereIn('payslip_id', $payslipScope(Payslip::allYears()->where('staff_id', $staffId)->where('status', 'paid'))->select('payslips.id'))
                ->sum('amount')
            : 0.0;

        $standalone = Tables::has('staff_extra_payments')
            ? (float) StaffExtraPayment::forStaff($staffId)->between($from, $to)
                ->where('status', StaffExtraPayment::STATUS_PAID)->whereNull('payslip_id')->sum('amount')
            : 0.0;

        $net = round((float) $slips->paid_net, 2);
        $recovered = round((float) $slips->paid_rec, 2);
        $extraLines = round($extraLines, 2);
        $standalone = round($standalone, 2);
        $received = round($net + $standalone, 2);

        // Advances requested in the scope; what is owed is a debt, so it is measured over all time.
        $adv = Tables::has('salary_advances')
            ? SalaryAdvance::query()->where('staff_id', $staffId)
                ->when($advFrom ?? $from, fn ($q, $d) => $q->whereDate('requested_at', '>=', $d))
                ->when($advTo ?? $to, fn ($q, $d) => $q->whereDate('requested_at', '<=', $d))
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) as taken,
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN recovered_amount ELSE 0 END), 0) as recovered,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending,
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END), 0) as n
                ")->first()
            : null;

        return [
            'paid_count' => (int) $slips->paid_n,
            'open_count' => (int) $slips->open_n,
            'open_net' => round((float) $slips->open_net, 2),
            'basic' => round((float) $slips->paid_basic, 2),
            'gross' => round((float) $slips->paid_gross, 2),
            'deductions' => round((float) $slips->paid_ded, 2),
            'net' => $net,
            'recovered' => $recovered,
            'extra_in_payslips' => $extraLines,
            'extra_standalone' => $standalone,
            // salary proper = what the payslips paid, minus the extra-duty lines that rode on them
            'salary_paid' => round($net - $extraLines, 2),
            'extra_paid' => round($extraLines + $standalone, 2),
            'received' => $received,
            // what was actually handed over: the payslip pay after the advance was kept back, plus extra pay paid on its own
            'cash' => round($received - $recovered, 2),
            'advance_taken' => round((float) ($adv->taken ?? 0), 2),
            'advance_recovered' => round((float) ($adv->recovered ?? 0), 2),
            'advance_pending' => round((float) ($adv->pending ?? 0), 2),
            'advance_count' => (int) ($adv->n ?? 0),
            'advance_outstanding' => Tables::has('salary_advances')
                ? round((float) SalaryAdvance::outstanding()->where('staff_id', $staffId)->selectRaw('COALESCE(SUM(amount - recovered_amount), 0) as o')->value('o'), 2)
                : 0.0,
        ];
    }

    /** Just the TOTAL RECEIVED of a scope (paid payslips' net pay + extra pay paid on its own). */
    public static function receivedTotal(int $staffId, Closure $payslipScope, ?string $from, ?string $to): float
    {
        $net = (float) $payslipScope(Payslip::allYears()->where('staff_id', $staffId)->where('status', 'paid'))->sum('net_pay');
        $standalone = Tables::has('staff_extra_payments')
            ? (float) StaffExtraPayment::forStaff($staffId)->between($from, $to)
                ->where('status', StaffExtraPayment::STATUS_PAID)->whereNull('payslip_id')->sum('amount')
            : 0.0;

        return round($net + $standalone, 2);
    }

    // ------------------------------------------------------------------ (a) salary table

    private static function salaryTable(ProfileContext $ctx, int $id, Closure $yearScope): LengthAwarePaginator
    {
        $order = $ctx->isAllYears() ? 'desc' : 'asc';
        $page = $yearScope(Payslip::allYears()->where('staff_id', $id))
            ->with('bankAccount')
            ->orderBy('period', $order)->orderBy('id', $order)
            ->paginate(12, ['*'], 'pay')->withQueryString()->fragment('tp-salary');

        $ids = $page->getCollection()->pluck('id');
        $extra = $ids->isEmpty() ? collect() : PayslipItem::query()->whereIn('payslip_id', $ids)->whereNotNull('extra_kind')->where('type', 'earning')
            ->selectRaw('payslip_id, SUM(amount) as a')->groupBy('payslip_id')->pluck('a', 'payslip_id');
        $items = $ids->isEmpty() ? collect() : PayslipItem::query()->whereIn('payslip_id', $ids)->orderBy('id')->get(['id', 'payslip_id', 'name', 'type', 'amount'])->groupBy('payslip_id');

        $page->setCollection($page->getCollection()->map(function (Payslip $p) use ($extra, $items) {
            $extras = round((float) ($extra[$p->id] ?? 0), 2);

            return [
                'payslip' => $p,
                'extras' => $extras,
                'allowances' => max(0.0, round((float) $p->gross_earnings - (float) $p->basic_salary - $extras, 2)),
                'payable' => $p->payableAmount(),
                'items' => $items->get($p->id, collect()),
            ];
        }));

        return $page;
    }

    // ------------------------------------------------------------------ (b) extra work

    private static function extraWork(ProfileContext $ctx, Request $request, int $id, ?string $from, ?string $to): ?array
    {
        if (! Tables::has('staff_extra_payments')) {
            return null;
        }

        $summary = app(ExtraPayService::class)->summaryFor($id, $from, $to, 0);

        $list = StaffExtraPayment::forStaff($id)->between($from, $to)
            ->orderByDesc('pay_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'ex')->withQueryString()->fragment('tp-extra');

        $periods = $list->getCollection()->pluck('payslip_id')->filter()->unique();
        $periods = $periods->isEmpty() ? collect() : Payslip::allYears()->withTrashed()->whereIn('id', $periods)->pluck('period', 'id');

        return ['summary' => $summary, 'list' => $list, 'periods' => $periods];
    }

    // ------------------------------------------------------------------ (c) exam duty

    private static function examDuty(ProfileContext $ctx, Request $request, int $id, ?string $from, ?string $to): array
    {
        $base = fn () => ExamDuty::allYears()->where('teacher_id', $id)
            ->when($from, fn ($q) => $q->whereDate('duty_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('duty_date', '<=', $to));

        $counts = $base()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $list = $base()->orderByDesc('duty_date')->orderByDesc('id')
            ->paginate(10, ['id', 'exam_id', 'duty_date', 'start_time', 'end_time', 'classroom_id', 'role', 'status', 'shift'], 'duty')->withQueryString()->fragment('tp-duty');

        $rows = $list->getCollection();
        $exams = Names::of(Exam::class, $rows->pluck('exam_id'));
        $rooms = Names::of(Classroom::class, $rows->pluck('classroom_id'), 'room_no');
        // What each duty paid: the extra-pay row raised from it (one per duty, ever).
        $pay = $rows->isEmpty() || ! Tables::has('staff_extra_payments') ? collect()
            : StaffExtraPayment::query()->where('source_type', (new ExamDuty)->getMorphClass())->whereIn('source_id', $rows->pluck('id'))
                ->get(['id', 'source_id', 'amount', 'status', 'paid_on'])->keyBy('source_id');

        $list->setCollection($rows->map(fn (ExamDuty $d) => [
            'duty' => $d,
            'exam' => $exams[$d->exam_id] ?? '—',
            'room' => $rooms[$d->classroom_id] ?? '—',
            'pay' => $pay->get($d->id),
        ]));

        return [
            'counts' => [
                'assigned' => (int) ($counts[ExamDuty::STATUS_ASSIGNED] ?? 0),
                'attended' => (int) ($counts[ExamDuty::STATUS_ATTENDED] ?? 0),
                'absent' => (int) ($counts[ExamDuty::STATUS_ABSENT] ?? 0),
                'cancelled' => (int) ($counts[ExamDuty::STATUS_CANCELLED] ?? 0),
            ],
            'list' => $list,
        ];
    }

    // ------------------------------------------------------------------ (d) advances

    private static function advances(ProfileContext $ctx, Request $request, int $id, ?string $from, ?string $to, Closure $yearScope): array
    {
        $list = SalaryAdvance::query()->where('staff_id', $id)
            ->when($from, fn ($q, $d) => $q->whereDate('requested_at', '>=', $d))
            ->when($to, fn ($q, $d) => $q->whereDate('requested_at', '<=', $d))
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->paginate(10, ['*'], 'adv')->withQueryString()->fragment('tp-advances');

        // The instalments: every payslip that holds back money for advances (paid = recovered, others = scheduled).
        $recoveries = $yearScope(Payslip::allYears()->where('staff_id', $id))
            ->where('advance_deduction', '>', 0)
            ->orderBy('period')->paginate(10, ['id', 'period', 'net_pay', 'advance_deduction', 'status', 'paid_on'], 'rec')->withQueryString()->fragment('tp-advances');

        return ['list' => $list, 'recoveries' => $recoveries];
    }

    // ------------------------------------------------------------------ printable statement

    /**
     * The earnings statement of a chosen period (for a loan or a tax return): payslips whose month falls
     * in the period, extra pay dated in it, advances requested in it, with the same totals as the tab.
     *
     * @return array<string,mixed>
     */
    public static function statement(Staff $staff, ?string $from, ?string $to): array
    {
        $fromMonth = $from ? substr($from, 0, 7) : null;
        $toMonth = $to ? substr($to, 0, 7) : null;
        $scope = fn ($q) => $q
            ->when($fromMonth, fn ($w, $m) => $w->where('period', '>=', $m))
            ->when($toMonth, fn ($w, $m) => $w->where('period', '<=', $m));

        $figures = self::figures($staff->id, $scope, $from, $to);

        $payslips = $scope(Payslip::allYears()->where('staff_id', $staff->id))->orderBy('period')->orderBy('id')->limit(600)->get();
        $extraByPayslip = $payslips->isEmpty() ? collect() : PayslipItem::query()->whereIn('payslip_id', $payslips->pluck('id'))
            ->whereNotNull('extra_kind')->where('type', 'earning')->selectRaw('payslip_id, SUM(amount) as a')->groupBy('payslip_id')->pluck('a', 'payslip_id');

        $extras = Tables::has('staff_extra_payments')
            ? StaffExtraPayment::forStaff($staff->id)->between($from, $to)->where('status', '!=', StaffExtraPayment::STATUS_CANCELLED)
                ->orderBy('pay_date')->orderBy('id')->limit(1000)->get()
            : collect();
        $summary = Tables::has('staff_extra_payments') ? app(ExtraPayService::class)->summaryFor($staff->id, $from, $to, 0) : null;

        $advances = Tables::has('salary_advances')
            ? SalaryAdvance::query()->where('staff_id', $staff->id)
                ->when($from, fn ($q, $d) => $q->whereDate('requested_at', '>=', $d))
                ->when($to, fn ($q, $d) => $q->whereDate('requested_at', '<=', $d))
                ->orderBy('requested_at')->orderBy('id')->limit(300)->get()
            : collect();

        return compact('figures', 'payslips', 'extraByPayslip', 'extras', 'summary', 'advances') + ['from' => $from, 'to' => $to];
    }

    /** Parse an optional Y-m-d query value; anything else is "no bound". */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
