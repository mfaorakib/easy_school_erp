<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Foundation\Models\Department;
use Modules\HumanResource\Models\Staff;

class DepartmentController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view', only: ['index', 'show']),
            new Middleware('permission:hr.create', only: ['create', 'store']),
            new Middleware('permission:hr.edit', only: ['edit', 'update']),
            new Middleware('permission:hr.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Department::class;
    }

    public function index(Request $request)
    {
        $departments = $this->scopeTrash(Department::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // One query for the whole page instead of one per row.
        $staffCounts = Staff::withTrashed()
            ->whereIn('department_id', $departments->pluck('id'))
            ->selectRaw('department_id, COUNT(*) as c')->groupBy('department_id')
            ->pluck('c', 'department_id');

        return view('humanresource::departments.index', compact('departments', 'staffCounts'));
    }

    public function show(Department $department)
    {
        $staffCount = Staff::withTrashed()->where('department_id', $department->id)->count();

        return view('humanresource::departments.show', compact('department', 'staffCount'));
    }

    public function create()
    {
        return view('humanresource::departments.form', ['department' => new Department(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        Department::create($this->validated($request));

        return redirect()->route('hr.departments.index')->with('status', __('a2.department_saved'));
    }

    public function edit(Department $department)
    {
        return view('humanresource::departments.form', compact('department'));
    }

    public function update(Request $request, Department $department)
    {
        $department->update($this->validated($request, $department));

        return redirect()->route('hr.departments.index')->with('status', __('a2.department_saved'));
    }

    public function destroy(Department $department)
    {
        if ($this->inUse($department)) {
            return back()->with('error', __('a2.department_in_use', ['name' => $department->name]));
        }

        $department->delete();

        return back()->with('status', __('kit.trashed', ['name' => $department->name]));
    }

    /** Same guard as destroy(): a department staff still hold can't be removed from under them. */
    protected function bulkDelete(Model $model): void
    {
        if (! $this->inUse($model)) {
            $model->delete();
        }
    }

    private function inUse(Department $department): bool
    {
        return Staff::where('department_id', $department->id)->exists();
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('departments', 'name')->ignore($department?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.unique' => __('a2.name_taken')]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
