<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\FeeService;

/**
 * Fees across every session.
 *
 * Every amount comes from FeeService::balance() — the same figure the collect screen and
 * the receipts use — never from a second formula. The only thing done here is loading the
 * relations WITHOUT the active-year scope: the fee master, fee type and discounts are
 * stored per session, so a plain eager load would return nothing for an earlier session
 * and balance() would read a billed amount of 0 for it.
 */
final class FeesTab
{
    private const LEDGER_PER_PAGE = 15;

    /**
     * Every assignment of the student, any session, with its balance.
     *
     * @return Collection<int,array{assignment:FeeAssignment,balance:array}>
     */
    public static function ledger(int $studentId): Collection
    {
        $service = app(FeeService::class);

        return FeeAssignment::allYears()
            ->where('student_id', $studentId)
            ->with([
                'master' => fn ($q) => $q->allYears()->withTrashed(),
                'master.type' => fn ($q) => $q->allYears()->withTrashed(),
                'discounts' => fn ($q) => $q->allYears(),
                'payments',
            ])
            ->get()
            ->map(fn (FeeAssignment $a) => ['assignment' => $a, 'balance' => $service->balance($a)])
            ->values();
    }

    /**
     * @param  Collection<int,array{assignment:FeeAssignment,balance:array}>  $rows
     * @return array{billed:float,discount:float,paid:float,due:float,late:float,count:int}
     */
    public static function totals(Collection $rows): array
    {
        return [
            'billed' => round((float) $rows->sum(fn ($r) => $r['balance']['amount']), 2),
            'discount' => round((float) $rows->sum(fn ($r) => $r['balance']['discount']), 2),
            'paid' => round((float) $rows->sum(fn ($r) => $r['balance']['settled']), 2),
            'due' => round((float) $rows->sum(fn ($r) => $r['balance']['due']), 2),
            'late' => round((float) $rows->sum(fn ($r) => $r['balance']['fineDue']), 2),
            'count' => $rows->count(),
        ];
    }

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $all = $ctx->ledger();
        $scope = $ctx->isAllYears()
            ? $all
            : $all->filter(fn ($r) => (int) $r['assignment']->academic_year_id === $ctx->yearId)->values();

        $startOf = fn ($yearId) => $ctx->years->get($yearId)?->start_date?->timestamp ?? 0;

        // One row per session, always for every session (the picker highlights the one being viewed).
        $perYear = $all
            ->groupBy(fn ($r) => (int) $r['assignment']->academic_year_id)
            ->map(fn ($rows, $yearId) => ['year_id' => (int) $yearId, 'year' => $ctx->yearTitle((int) $yearId), 'placement' => $ctx->placement($ctx->recordFor((int) $yearId))] + self::totals($rows))
            ->sortByDesc(fn ($y) => $startOf($y['year_id']))
            ->values();

        // The ledger (one line per fee), paginated in memory: the balances are already computed.
        $ordered = $scope->sortBy([
            fn ($a, $b) => $startOf($b['assignment']->academic_year_id) <=> $startOf($a['assignment']->academic_year_id),
            fn ($a, $b) => $b['assignment']->id <=> $a['assignment']->id,
        ])->values();
        $page = max(1, (int) $request->query('fee_page', 1));
        $ledger = new LengthAwarePaginator(
            $ordered->slice(($page - 1) * self::LEDGER_PER_PAGE, self::LEDGER_PER_PAGE)->values(),
            $ordered->count(),
            self::LEDGER_PER_PAGE,
            $page,
            ['path' => $request->url(), 'pageName' => 'fee_page', 'query' => $request->except('fee_page')],
        );

        $assignmentIds = $scope->map(fn ($r) => $r['assignment']->id)->all();
        $feeNames = $all->mapWithKeys(fn ($r) => [$r['assignment']->id => $r['assignment']->master?->type?->name ?? '—'])->all();

        $payments = FeePayment::query()
            ->whereIn('fee_assignment_id', $assignmentIds ?: [0])
            ->orderByDesc('paid_on')->orderByDesc('id')
            ->paginate(10, ['*'], 'pay_page')
            ->withQueryString();

        $fines = StudentFine::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->orderByDesc('fine_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'fine_page')
            ->withQueryString();

        // Money still to pay, whichever session it belongs to: fees + late fines + fines nobody has collected or waived.
        $allTotals = self::totals($all);
        $pendingFines = round((float) StudentFine::allYears()
            ->where('student_id', $ctx->student->id)
            ->where('is_collected', false)->whereNull('waived_at')
            ->sum('amount'), 2);

        return [
            'scopeTotals' => self::totals($scope),
            'allTotals' => $allTotals,
            'pendingFines' => $pendingFines,
            'outstanding' => round($allTotals['due'] + $allTotals['late'] + $pendingFines, 2),
            'perYear' => $perYear,
            'ledger' => $ledger,
            'payments' => $payments,
            'feeNames' => $feeNames,
            'fines' => $fines,
            'carry' => self::carryForwards($ctx),
            'stipends' => self::stipends($ctx, $request),
        ];
    }

    /** Opening balances carried into a session from the one before (informational: the unpaid fees are still in the ledger). */
    private static function carryForwards(ProfileContext $ctx): Collection
    {
        if (! TableGuard::has('fee_carry_forwards')) {
            return collect();
        }

        return FeeCarryForward::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->orderByDesc('id')
            ->get();
    }

    private static function stipends(ProfileContext $ctx, Request $request): ?Collection
    {
        if (! TableGuard::has('stipend_awards', 'stipend_programs') || ! $request->user()?->can('stipends.view')) {
            return null;
        }

        return StipendAward::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->with('program')
            ->withSum('disbursements as paid_sum', 'amount')
            ->orderByDesc('id')
            ->get();
    }
}
