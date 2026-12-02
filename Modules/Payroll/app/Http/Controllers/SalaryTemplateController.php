<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Http\Controllers\Concerns\GuardsBulkDelete;
use Modules\Payroll\Models\SalaryComponent;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffSalary;
use Modules\Payroll\Services\PayrollService;

class SalaryTemplateController extends Controller implements HasMiddleware
{
    use GuardsBulkDelete;
    use ManagesTrash { bulk as protected trashBulk; }

    /** Editing a template (and its components) needs `payroll.edit`; trashing, restoring and deleting one for good needs `payroll.delete`. */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index', 'show']),
            new Middleware('permission:payroll.create', only: ['create', 'store']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update', 'addComponent', 'removeComponent']),
            new Middleware('permission:payroll.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly PayrollService $payroll) {}

    protected function trashModel(): string
    {
        return SalaryTemplate::class;
    }

    public function index(Request $request)
    {
        $templates = $this->scopeTrash(SalaryTemplate::query()->withCount('components')->with('components'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $totals = $templates->getCollection()->mapWithKeys(fn ($t) => [$t->id => $this->payroll->templateTotals($t)]);

        return view('payroll::templates.index', compact('templates', 'totals'));
    }

    public function show(SalaryTemplate $template)
    {
        $template->load('components');
        $totals = $this->payroll->templateTotals($template);
        $staffCount = StaffSalary::where('salary_template_id', $template->id)->count();

        return view('payroll::templates.show', compact('template', 'totals', 'staffCount'));
    }

    public function create()
    {
        return view('payroll::templates.form', ['template' => new SalaryTemplate, 'totals' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->templateRules(), $this->templateMessages());
        $data['is_active'] = $request->boolean('is_active');

        $t = SalaryTemplate::create($data);

        return redirect()->route('payroll.templates.edit', $t)->with('status', __('a3.template_created'));
    }

    public function edit(SalaryTemplate $template)
    {
        $template->load('components');
        $totals = $this->payroll->templateTotals($template);

        return view('payroll::templates.form', compact('template', 'totals'));
    }

    public function update(Request $request, SalaryTemplate $template)
    {
        $data = $request->validate($this->templateRules($template), $this->templateMessages());
        $data['is_active'] = $request->boolean('is_active');

        // Percent components follow the basic, so a lower basic can pull the pay under the deductions.
        $this->assertNetNotNegative((float) $data['basic_salary'], $template->components, 'basic_salary');

        $template->update($data);

        return redirect()->route('payroll.templates.index')->with('status', __('a3.template_updated'));
    }

    public function destroy(SalaryTemplate $template): RedirectResponse
    {
        if ($reason = $this->deleteBlocker($template)) {
            return back()->with('error', $reason);
        }

        $template->delete();

        return redirect()->route('payroll.templates.index')->with('status', __('kit.trashed', ['name' => $template->name]));
    }

    public function bulk(Request $request): RedirectResponse
    {
        return $this->guardedBulk($request, fn () => $this->trashBulk($request));
    }

    /** Staff still paid by a template would silently drop out of payroll if it vanished. */
    protected function deleteBlocker(Model $model): ?string
    {
        $n = StaffSalary::where('salary_template_id', $model->id)->count();

        return $n > 0 ? __('a3.template_in_use', ['n' => $n]) : null;
    }

    public function addComponent(Request $request, SalaryTemplate $template)
    {
        $data = $request->validate([
            'component_name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:earning,deduction'],
            'calc_type' => ['required', 'in:fixed,percent'],
            // decimal(12,2) column; a percentage over 100 would pay out more than the basic.
            'value' => ['required', 'numeric', 'min:0.01', 'decimal:0,2', 'max:9999999.99',
                Rule::when($request->input('calc_type') === 'percent', ['max:100'])],
        ]);
        $data['name'] = $data['component_name'];
        unset($data['component_name']);

        $template->load('components');
        $new = new SalaryComponent($data);
        $this->assertNetNotNegative((float) $template->basic_salary, $template->components->push($new), 'value');

        $position = (int) $template->components()->max('position') + 1;
        $template->components()->create($data + ['position' => $position]);

        return redirect()->route('payroll.templates.edit', $template)->with('status', __('a3.component_added'));
    }

    public function removeComponent(SalaryComponent $component)
    {
        $t = $component->template;
        $t->load('components');

        // Taking out an earning must not leave the deductions bigger than what is left.
        $this->assertNetNotNegative((float) $t->basic_salary, $t->components->reject(fn ($c) => $c->id === $component->id), 'value');

        $component->delete();

        return redirect()->route('payroll.templates.edit', $t)->with('status', __('a3.component_removed'));
    }

    /**
     * QA P-1: a template whose deductions are larger than its earnings produced a
     * negative net pay (−475,100 in the report). Refused wherever it could arise.
     *
     * @param  iterable<SalaryComponent>  $components
     */
    private function assertNetNotNegative(float $basic, iterable $components, string $field): void
    {
        $totals = $this->payroll->totalsFor($basic, $components);

        if ($totals['net'] < 0) {
            throw ValidationException::withMessages([
                $field => __('a3.net_negative', [
                    'deductions' => number_format($totals['deductions'], 2),
                    'gross' => number_format($totals['gross'], 2),
                ]),
            ]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function templateRules(?SalaryTemplate $template = null): array
    {
        return [
            // One template per name within a session (QA P-2). Laravel's unique also
            // counts a template sitting in the Trash — hence the wording of the message.
            'name' => ['required', 'string', 'max:150',
                Rule::unique('salary_templates', 'name')
                    ->where('academic_year_id', Context::academicYearId())
                    ->ignore($template?->id)],
            // decimal(12,2) column: cap it so a typo can't reach the database out of range (a 500);
            // a template that pays nothing is not a template, and a third decimal is not money.
            'basic_salary' => ['required', 'numeric', 'min:0.01', 'max:9999999.99', 'decimal:0,2'],
        ];
    }

    /**  array<string, string> */
    private function templateMessages(): array
    {
        return [
            'name.unique' => __('a3.template_name_taken'),
            'basic_salary.min' => __('a3.basic_positive'),
            'basic_salary.decimal' => __('a3.two_decimals'),
        ];
    }
}
