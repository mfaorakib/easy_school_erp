<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\HumanResource\Models\Staff;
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
        $withoutTemplate = Staff::where('is_active', true)->whereNotIn('id', StaffSalary::pluck('staff_id'))->count();
        $withoutTemplateButPaid = Staff::where('is_active', true)->where('basic_salary', '>', 0)
            ->whereNotIn('id', StaffSalary::pluck('staff_id'))->count();
        $period = now()->format('Y-m');

        return view('payroll::generate.create', compact('assignedCount', 'withoutTemplate', 'withoutTemplateButPaid', 'period'));
    }

    public function store(Request $request, PayrollService $payroll)
    {
        // A payroll month that has not started yet has nothing to pay: it
        // produced payslips for 2030-01 that staff then saw in their portal.
        $request->validate([
            'period' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m'), 'after_or_equal:2000-01'],
            'include_untemplated' => ['nullable', 'boolean'],
        ], [
            'period.before_or_equal' => __('a3.period_not_started'),
            'period.after_or_equal' => __('a3.period_too_old'),
        ]);

        $report = $payroll->generateReport($request->period, $request->boolean('include_untemplated'));

        // QA M-8: a bare "0 payslip(s) generated" did not say why. Say it.
        return redirect()->route('payroll.payslips.index', ['period' => $request->period])
            ->with($report['created'] > 0 ? 'status' : 'error', $this->message($report, $request->period));
    }

    /** @param  array{created:int, already:int, already_trashed:int, no_template:int, negative:int, from_basic:int}  $r */
    private function message(array $r, string $period): string
    {
        $parts = [__('a3.generated_n', ['n' => $r['created'], 'period' => $period])];

        if ($r['from_basic'] > 0) {
            $parts[] = __('a3.generated_from_basic', ['n' => $r['from_basic']]);
        }
        if ($r['already'] > 0) {
            $parts[] = __('a3.generated_already', ['n' => $r['already']])
                .($r['already_trashed'] > 0 ? ' '.__('a3.generated_already_trashed', ['n' => $r['already_trashed']]) : '');
        }
        if ($r['no_template'] > 0) {
            $parts[] = __('a3.generated_no_template', ['n' => $r['no_template']]);
        }
        if ($r['negative'] > 0) {
            $parts[] = __('a3.generated_negative', ['n' => $r['negative']]);
        }
        if ($r['created'] === 0 && $r['already'] === 0 && $r['no_template'] === 0 && $r['negative'] === 0) {
            $parts[] = __('a3.generated_nobody');
        }

        return implode(' ', $parts);
    }
}
