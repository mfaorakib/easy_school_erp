<?php

namespace Modules\Accounting\Http\Controllers;

use App\Core\Concerns\ResolvesAcademicYear;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Accounting\Services\AccountingService;

class ReportController extends Controller implements HasMiddleware
{
    use ResolvesAcademicYear;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['summary']),
        ];
    }

    /**
     * Income/expense summary for one academic session, or for an explicit date
     * window inside it.
     *
     * Defaults to the whole of the active session rather than the current
     * month: "what did this session earn" is the question this page exists to
     * answer, and a session's profit is not a calendar slice — money for last
     * session collected in January belongs to last session. Choosing a year
     * filters by academic_year_id (stamped at creation), so it lands in the
     * right session however the dates fall. Supplying from/to narrows further
     * within that; clearing the year gives an all-time, date-only view.
     */
    public function summary(Request $request, AccountingService $accounting)
    {
        // Absent means the active session here: "what did this session earn"
        // is the question the page exists to answer.
        $filter = $this->academicYearFilter($request);

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        $from = $request->input('from') ?: null;
        $to = $request->input('to') ?: null;

        $data = $accounting->summary($from, $to, $filter['yearId']);

        $perPage = TableQuery::perPage($request);
        $incomeRows = $this->paginateRows($data['income_by_head'], $perPage, 'income_page');
        $expenseRows = $this->paginateRows($data['expense_by_head'], $perPage, 'expense_page');

        return view('accounting::summary', $filter + [
            'data' => $data,
            'from' => $from,
            'to' => $to,
            'incomeRows' => $incomeRows,
            'expenseRows' => $expenseRows,
        ]);
    }

    /** A head => amount array as a paginator, so a long chart of accounts pages like every other table. */
    private function paginateRows(array $rows, int $perPage, string $pageName): LengthAwarePaginator
    {
        $page = max(1, (int) request()->query($pageName, 1));

        return (new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage, true),
            count($rows),
            $perPage,
            $page,
            ['path' => request()->url(), 'pageName' => $pageName],
        ))->withQueryString();
    }
}
