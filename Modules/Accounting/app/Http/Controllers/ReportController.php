<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Accounting\Http\Controllers\Concerns\ResolvesAcademicYear;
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

        $from = $request->input('from') ?: null;
        $to   = $request->input('to') ?: null;

        $data = $accounting->summary($from, $to, $filter['yearId']);

        return view('accounting::summary', $filter + [
            'data' => $data,
            'from' => $from,
            'to'   => $to,
        ]);
    }
}
