<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffSalary;
use Modules\Payroll\Services\PayrollService;

/**
 * Which salary template each staff member is paid by.
 *
 * The list is of assignments (Active | Trash). Staff who have NO template are
 * listed beneath it with the basic salary typed on their staff form, because that
 * figure is not used by payroll on its own (QA M-8) and people kept wondering why
 * a new member of staff got no payslip.
 */
class StaffSalaryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index', 'show']),
            new Middleware('permission:payroll.create', only: ['create', 'store']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update']),
            new Middleware('permission:payroll.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly PayrollService $payroll) {}

    protected function trashModel(): string
    {
        return StaffSalary::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->staff?->displayName() ?? '#'.$model->staff_id;
    }

    public function index(Request $request)
    {
        $templateId = $request->integer('salary_template_id') ?: null;

        $assignments = $this->scopeTrash(StaffSalary::query()->with(['staff.designation', 'template']), $request)
            ->when($templateId, fn ($q) => $q->where('salary_template_id', $templateId))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'staff.staff_no', 'template.name']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $templates = SalaryTemplate::orderBy('name')->pluck('name', 'id');

        // Active staff with no live assignment: their staff-form basic salary is NOT used by payroll.
        $assignedIds = StaffSalary::pluck('staff_id');
        $unassigned = Staff::where('is_active', true)
            ->whereNotIn('id', $assignedIds)
            ->orderBy('full_name')
            ->paginate(10, ['*'], 'unassigned_page')
            ->withQueryString();

        return view('payroll::staff.index', compact('assignments', 'templates', 'unassigned', 'templateId'));
    }

    public function show(StaffSalary $staffSalary)
    {
        $staffSalary->load(['staff.designation', 'template.components']);
        $totals = $staffSalary->template ? $this->payroll->templateTotals($staffSalary->template) : null;

        return view('payroll::staff.show', ['assignment' => $staffSalary, 'totals' => $totals]);
    }

    public function create(Request $request)
    {
        return view('payroll::staff.form', [
            'assignment' => new StaffSalary(['staff_id' => $request->integer('staff_id') ?: null]),
            'staffOptions' => $this->staffOptions(),
            'templates' => $this->templateOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'salary_template_id' => ['required', Rule::exists('salary_templates', 'id')->whereNull('deleted_at')],
        ]);

        $this->payroll->assignTemplate((int) $data['staff_id'], (int) $data['salary_template_id']);

        return redirect()->route('payroll.staff.index')->with('status', __('a3.template_assigned'));
    }

    public function edit(StaffSalary $staffSalary)
    {
        $staffSalary->load('staff');

        return view('payroll::staff.form', [
            'assignment' => $staffSalary,
            'staffOptions' => null,
            'templates' => $this->templateOptions($staffSalary->salary_template_id),
        ]);
    }

    public function update(Request $request, StaffSalary $staffSalary)
    {
        $data = $request->validate([
            'salary_template_id' => ['required', Rule::exists('salary_templates', 'id')->whereNull('deleted_at')],
        ]);

        $staffSalary->update($data);

        return redirect()->route('payroll.staff.index')->with('status', __('a3.template_assigned'));
    }

    public function destroy(StaffSalary $staffSalary): RedirectResponse
    {
        $name = $this->trashName($staffSalary->load('staff'));
        $staffSalary->delete();

        return redirect()->route('payroll.staff.index')->with('status', __('kit.trashed', ['name' => $name]));
    }

    /** Active staff who do not have a salary template yet (or whose assignment is in the trash). */
    private function staffOptions()
    {
        return Staff::where('is_active', true)
            ->whereNotIn('id', StaffSalary::pluck('staff_id'))
            ->orderBy('full_name')->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->displayName().($s->staff_no ? ' ('.$s->staff_no.')' : '')]);
    }

    /** Active templates, plus the one already assigned (it may have been deactivated since). */
    private function templateOptions(?int $current = null)
    {
        return SalaryTemplate::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current))
            ->orderBy('name')->pluck('name', 'id');
    }
}
