<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\PayrollService;

class PayrollReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['summary']),
        ];
    }

    public function summary(Request $request, PayrollService $payroll)
    {
        $period = $request->input('period');
        $period = is_string($period) && preg_match('/^\d{4}-\d{2}$/', $period) ? $period : now()->format('Y-m');

        $data = $payroll->summary($period);

        $payslips = Payslip::period($period)->with('staff')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'staff.staff_no']))
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $periods = Payslip::select('period')->distinct()->orderByDesc('period')->pluck('period');

        return view('payroll::summary', compact('data', 'period', 'payslips', 'periods'));
    }
}
