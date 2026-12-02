<?php

namespace Modules\Leave\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;

class LeaveTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** A leave type is one of the school's leave policies; nobody is granted more than a year of it. */
    public const MAX_DAYS = 366;

    public static function middleware(): array
    {
        // One permission governs the whole leave-type setup (viewing it too) — as before.
        return [new Middleware('permission:leave.types.manage')];
    }

    protected function trashModel(): string
    {
        return LeaveType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(LeaveType::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('leave::types.index', compact('types'));
    }

    public function show(LeaveType $type)
    {
        return view('leave::types.show', [
            'type' => $type,
            'staffRequests' => LeaveApplication::where('leave_type_id', $type->id)->count(),
            'studentRequests' => StudentLeaveApplication::where('leave_type_id', $type->id)->count(),
        ]);
    }

    public function create()
    {
        return view('leave::types.form', ['type' => new LeaveType(['is_active' => true, 'for_students' => false])]);
    }

    public function store(Request $request)
    {
        LeaveType::create($this->validated($request));

        return redirect()->route('leave.types.index')->with('status', __('a2.leave_type_saved'));
    }

    public function edit(LeaveType $type)
    {
        return view('leave::types.form', compact('type'));
    }

    public function update(Request $request, LeaveType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('leave.types.index')->with('status', __('a2.leave_type_saved'));
    }

    public function destroy(LeaveType $type)
    {
        if ($this->inUse($type)) {
            return back()->with('error', __('a2.leave_type_in_use', ['name' => $type->name]));
        }

        $type->delete();

        return back()->with('status', __('kit.trashed', ['name' => $type->name]));
    }

    /** Same guard as destroy(): a type with applications on it is switched off, not removed. */
    protected function bulkDelete(Model $model): void
    {
        if (! $this->inUse($model)) {
            $model->delete();
        }
    }

    private function inUse(LeaveType $type): bool
    {
        return LeaveApplication::where('leave_type_id', $type->id)->exists()
            || StudentLeaveApplication::where('leave_type_id', $type->id)->exists();
    }

    private function validated(Request $request, ?LeaveType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('leave_types', 'name')
                    ->where('academic_year_id', Context::academicYearId())
                    ->ignore($type?->id)],
            // 0 days would make the type unusable, 1000 is more than a year.
            'days_allowed' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'is_active' => ['sometimes', 'boolean'],
            'for_students' => ['sometimes', 'boolean'],
        ], ['name.unique' => __('a2.name_taken')]);

        $data['is_active'] = $request->boolean('is_active');
        $data['for_students'] = $request->boolean('for_students');

        return $data;
    }
}
