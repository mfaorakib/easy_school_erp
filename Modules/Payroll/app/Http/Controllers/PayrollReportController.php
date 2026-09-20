<?php

namespace Modules\Payroll\Http\Controllers;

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
        $period = $request->input('period', now()->format('Y-m'));

        $data = $payroll->summary($period);

        $payslips = Payslip::period($period)->with('staff')->orderBy('id')->get();

        $periods = Payslip::select('period')->distinct()->orderByDesc('period')->pluck('period');

        return view('payroll::summary', compact('data', 'period', 'payslips', 'periods'));
    }
}
