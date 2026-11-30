<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Payroll\Models\SalaryComponent;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;

class SalaryTemplateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index']),
            new Middleware('permission:payroll.create', only: ['create', 'store']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update', 'destroy', 'addComponent', 'removeComponent']),
        ];
    }

    public function index(PayrollService $payroll)
    {
        $templates = SalaryTemplate::withCount('components')->orderBy('name')->get();
        $totals = $templates->mapWithKeys(fn ($t) => [$t->id => $payroll->templateTotals($t)]);

        return view('payroll::templates.index', compact('templates', 'totals'));
    }

    public function create()
    {
        return view('payroll::templates.form', ['template' => new SalaryTemplate, 'totals' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->templateRules());
        $data['is_active'] = $request->boolean('is_active');

        $t = SalaryTemplate::create($data);

        return redirect()->route('payroll.templates.edit', $t)->with('status', 'Template created — add components.');
    }

    public function edit(SalaryTemplate $template, PayrollService $payroll)
    {
        $template->load('components');
        $totals = $payroll->templateTotals($template);

        return view('payroll::templates.form', compact('template', 'totals'));
    }

    public function update(Request $request, SalaryTemplate $template)
    {
        $data = $request->validate($this->templateRules());
        $data['is_active'] = $request->boolean('is_active');

        $template->update($data);

        return redirect()->route('payroll.templates.index')->with('status', 'Template updated.');
    }

    public function destroy(SalaryTemplate $template)
    {
        $template->delete();

        return redirect()->route('payroll.templates.index')->with('status', 'Template deleted.');
    }

    public function addComponent(Request $request, SalaryTemplate $template)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:earning,deduction'],
            'calc_type' => ['required', 'in:fixed,percent'],
            // decimal(12,2) column; a percentage over 100 would pay out more than the basic.
            'value' => ['required', 'numeric', 'min:0', 'max:9999999.99',
                Rule::when($request->input('calc_type') === 'percent', ['max:100'])],
        ]);

        $position = (int) $template->components()->max('position') + 1;
        $template->components()->create($request->only('name', 'type', 'calc_type', 'value') + ['position' => $position]);

        return redirect()->route('payroll.templates.edit', $template)->with('status', 'Component added.');
    }

    public function removeComponent(SalaryComponent $component)
    {
        $t = $component->template;
        $component->delete();

        return redirect()->route('payroll.templates.edit', $t)->with('status', 'Component removed.');
    }

    /** @return array<string, array<int, mixed>> */
    private function templateRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            // decimal(12,2) column: cap it so a typo can't reach the database out of range (a 500).
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
        ];
    }
}
