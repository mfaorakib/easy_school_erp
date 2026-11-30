<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Payroll\Models\StaffSalary;
use Modules\Payroll\Services\PayrollService;

class GenerateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['create']),
            new Middleware('permission:payroll.generate', only: ['store']),
        ];
    }

    public function create()
    {
        $assignedCount = StaffSalary::count();
        $period = now()->format('Y-m');

        return view('payroll::generate.create', compact('assignedCount', 'period'));
    }

    public function store(Request $request, PayrollService $payroll)
    {
        // A payroll month that has not started yet has nothing to pay: it
        // produced payslips for 2030-01 that staff then saw in their portal.
        $request->validate([
            'period' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
        ], [
            'period.before_or_equal' => 'Payroll cannot be generated for a month that has not started yet.',
        ]);

        $n = $payroll->generateBatch($request->period);

        return redirect()->route('payroll.payslips.index', ['period' => $request->period])
            ->with('status', $n.' payslip(s) generated for '.$request->period.'.');
    }
}
