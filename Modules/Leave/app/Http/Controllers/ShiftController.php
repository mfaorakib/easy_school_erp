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
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\Shift;
use Modules\Leave\Models\StaffShift;
use Modules\Leave\Services\LeaveService;

class ShiftController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        // One permission governs shifts and who works them (viewing included) — as before.
        return [new Middleware('permission:leave.shifts.manage')];
    }

    protected function trashModel(): string
    {
        return Shift::class;
    }

    public function index(Request $request)
    {
        $shifts = $this->scopeTrash(Shift::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('start_time')->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $staffCounts = StaffShift::whereIn('shift_id', $shifts->pluck('id'))
            ->selectRaw('shift_id, COUNT(*) as c')->groupBy('shift_id')->pluck('c', 'shift_id');

        return view('leave::shifts.index', compact('shifts', 'staffCounts'));
    }

    public function show(Shift $shift)
    {
        $staffCount = StaffShift::where('shift_id', $shift->id)->count();

        return view('leave::shifts.show', compact('shift', 'staffCount'));
    }

    public function create()
    {
        return view('leave::shifts.form', ['shift' => new Shift(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        Shift::create($this->validated($request));

        return redirect()->route('leave.shifts.index')->with('status', __('a2.shift_saved'));
    }

    public function edit(Shift $shift)
    {
        return view('leave::shifts.form', compact('shift'));
    }

    public function update(Request $request, Shift $shift)
    {
        $shift->update($this->validated($request, $shift));

        return redirect()->route('leave.shifts.index')->with('status', __('a2.shift_saved'));
    }

    public function destroy(Shift $shift)
    {
        if ($this->inUse($shift)) {
            return back()->with('error', __('a2.shift_in_use', ['name' => $shift->name]));
        }

        $shift->delete();

        return back()->with('status', __('kit.trashed', ['name' => $shift->name]));
    }

    /** Same guard as destroy(): a shift people still work can't be removed from under them. */
    protected function bulkDelete(Model $model): void
    {
        if (! $this->inUse($model)) {
            $model->delete();
        }
    }

    private function inUse(Shift $shift): bool
    {
        return StaffShift::where('shift_id', $shift->id)->exists();
    }

    // ------------------------------------------------------ Assign shifts

    /** Who works which shift: every active staff member, with their current shift. */
    public function assignIndex(Request $request)
    {
        $staff = Staff::where('is_active', true)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['full_name', 'staff_no']))
            ->orderBy('full_name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $assigned = StaffShift::with('shift')->whereIn('staff_id', $staff->pluck('id'))->get()->keyBy('staff_id');

        return view('leave::shifts.assign', compact('staff', 'assigned'));
    }

    public function assignEdit(Staff $staff)
    {
        return view('leave::shifts.assign-form', [
            'staff' => $staff,
            'assignment' => StaffShift::where('staff_id', $staff->id)->first(),
            'shifts' => Shift::active()->orderBy('start_time')->get()
                ->mapWithKeys(fn ($s) => [$s->id => $s->name.' — '.$s->timeLabel()]),
        ]);
    }

    /** `shift_id` empty means "no shift" — the assignment is removed. */
    public function assign(Request $request, LeaveService $leave)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'shift_id' => ['nullable', 'integer', Rule::exists('shifts', 'id')
                ->where('is_active', true)
                ->where('academic_year_id', Context::academicYearId())
                ->whereNull('deleted_at')],
        ]);

        $shiftId = filled($data['shift_id'] ?? null) ? (int) $data['shift_id'] : null;
        $leave->assignShift((int) $data['staff_id'], $shiftId);

        return redirect()->route('leave.shifts.assign')
            ->with('status', $shiftId ? __('a2.shift_assigned') : __('a2.shift_unassigned'));
    }

    public function unassign(Staff $staff, LeaveService $leave)
    {
        $leave->assignShift($staff->id, null);

        return back()->with('status', __('a2.shift_unassigned'));
    }

    private function validated(Request $request, ?Shift $shift = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('shifts', 'name')->where('academic_year_id', Context::academicYearId())->ignore($shift?->id)],
            // date_format guards the DB: a non-time value used to reach MySQL and blow up as
            // SQL 1292 (a 500) instead of a field error. The end must be after the start.
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => __('a2.name_taken'),
            'end_time.after' => __('a2.shift_end_after_start'),
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
