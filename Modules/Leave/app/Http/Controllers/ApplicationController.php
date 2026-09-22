<?php

namespace Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;

/**
 * Staff leave applications.
 *
 * Everything here is scoped to the signed-in user's own staff record unless
 * they hold `leave.approve` (the permission that already marks the people who
 * administer other people's leave). Without that scoping any teacher could
 * file — and delete — leave in a colleague's name, and read the whole school's
 * applications, simply by holding `leave.apply` like everyone else.
 */
class ApplicationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:leave.view', only: ['index']),
            new Middleware('permission:leave.apply', only: ['create', 'store', 'destroy']),
        ];
    }

    public function index()
    {
        $applications = LeaveApplication::with(['staff', 'type'])
            ->unless($this->managesAllLeave(), fn ($q) => $q->where('staff_id', $this->ownStaffId()))
            ->latest('id')
            ->paginate(20);

        return view('leave::applications.index', compact('applications'));
    }

    public function create()
    {
        // A manager picks any active staff member; everyone else may only ever
        // pick themselves, so the select offers exactly one option.
        $staff = $this->managesAllLeave()
            ? Staff::where('is_active', true)->orderBy('full_name')->get()
            : Staff::where('id', $this->ownStaffId())->get();

        return view('leave::applications.form', [
            'staff' => $staff,
            'types' => LeaveType::active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, LeaveService $leave)
    {
        $data = $request->validate([
            'staff_id'      => ['required', 'exists:staff,id'],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'from_date'     => ['required', 'date'],
            'to_date'       => ['required', 'date', 'after_or_equal:from_date'],
            'reason'        => ['nullable', 'string', 'max:500'],
        ]);

        // Re-checked server-side: the dropdown above is not a security control,
        // a hand-crafted POST can still name any staff_id.
        $this->authorizeStaff((int) $data['staff_id']);

        try {
            $leave->apply($request->only('staff_id', 'leave_type_id', 'from_date', 'to_date', 'reason'));
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('leave.applications.index')->with('status', 'Leave application submitted.');
    }

    public function destroy(LeaveApplication $application)
    {
        $this->authorizeStaff((int) $application->staff_id);

        $application->delete();

        return redirect()->route('leave.applications.index')->with('status', 'Application deleted.');
    }

    /** Whether this user administers other people's leave, rather than only their own. */
    private function managesAllLeave(): bool
    {
        return (bool) auth()->user()?->can('leave.approve');
    }

    /** The signed-in user's own staff row id, or null when they have no staff profile. */
    private function ownStaffId(): ?int
    {
        return Staff::where('user_id', auth()->id())->value('id');
    }

    /** Allow acting on $staffId only for a manager, or for the user's own record. */
    private function authorizeStaff(int $staffId): void
    {
        if ($this->managesAllLeave()) {
            return;
        }

        abort_unless($staffId === $this->ownStaffId(), 403, 'You may only manage your own leave.');
    }
}
