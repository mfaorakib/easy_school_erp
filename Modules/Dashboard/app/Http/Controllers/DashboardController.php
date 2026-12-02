<?php

namespace Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Enums\Role;
use Modules\Dashboard\Models\Todo;
use Modules\Dashboard\Services\DashboardService;
use Modules\StaffPortal\Services\StaffPortalService;

class DashboardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:dashboard.view'),
        ];
    }

    public function index(DashboardService $dashboard, StaffPortalService $staffPortal)
    {
        $user = auth()->user();

        // Parents and students hold `dashboard.view` for their own portal, so
        // permission alone let them land on the staff dashboard — empty of
        // menu items, but not where they belong. Send them to their portal.
        if ($user?->hasAnyRole([Role::Parents->value, Role::Student->value])) {
            return redirect()->route('portal.dashboard');
        }

        $isTeacherOnly = $this->isTeacherOnly($user);
        $classIds = $isTeacherOnly ? $this->teacherClassIds($user, $dashboard, $staffPortal) : [];

        // M-13: what the dashboard computes AND shows follows what the user may open. A
        // receptionist without students.view used to see the student/teacher/staff/guardian
        // counts, a driver the school's bank balance. The charts' data is only fetched when it will be shown.
        $see = $this->visibility($user);
        $role = $user->getRoleNames()->first() ?? 'all';

        return view('dashboard::index', [
            'viewMode' => $isTeacherOnly ? 'teacher' : 'admin',
            'see' => $see,
            'kpis' => $dashboard->kpis(),
            'finance' => $see['finance'] ? $dashboard->finance() : null,
            'attendance' => $see['attendance'] ? $dashboard->attendanceToday($classIds) : null,
            'staffAttendance' => $see['staffAttendance'] ? $dashboard->staffAttendanceToday() : null,
            'attendanceTrend' => $see['attendance'] ? $dashboard->attendanceTrend(7, $classIds) : null,
            'feeCollectionTrend' => $see['fees'] ? $dashboard->feeCollectionTrend() : null,
            'studentsByClass' => $see['students'] ? $dashboard->studentsByClass($classIds) : null,
            'examResults' => $see['exams'] ? $dashboard->examResultDistribution(null, $classIds) : null,
            'feeDueStatus' => $see['fees'] ? $dashboard->feeDueStatus($classIds) : null,
            'notices' => $dashboard->notices(5, $user->hasRole(Role::SuperAdmin->value) ? null : $role),
            'events' => $dashboard->upcomingEvents(),
            'activity' => $dashboard->recentActivity(6, $user),
            'todos' => Todo::forUser(auth()->id())->get(),
        ]);
    }

    /**
     * Which dashboard sections the user may see, by the permission of the page each one summarises.
     * One place, so the view, the data and the JSON widget endpoint can never disagree.
     *
     * @return array<string,bool>
     */
    private function visibility(?User $user): array
    {
        $can = fn (string ...$p) => $user && $user->canAny($p);

        return [
            'students' => $can('students.view'),
            'staff' => $can('hr.view'),
            'classes' => $can('academic.view'),
            'finance' => $can('accounting.view'),
            'fees' => $can('fees.view'),
            'attendance' => $can('attendance.student.view'),
            'staffAttendance' => $can('attendance.staff.view'),
            'exams' => $can('examination.results.view'),
        ];
    }

    /**
     * JSON refresh for a single chart widget, driven by its period toggle
     * (7/30 days, 6/12 months) without a full page reload. Scoped the same
     * way as the initial page load, so a Teacher's toggle click can't widen
     * their view to school-wide figures by hitting this endpoint directly.
     */
    public function widget(Request $request, DashboardService $dashboard, StaffPortalService $staffPortal)
    {
        $request->validate(['widget' => ['required', 'in:finance,attendance-trend,fee-trend']]);

        $user = auth()->user();

        // The chart's data is as private as the chart itself.
        $see = $this->visibility($user);
        abort_unless(match ($request->string('widget')->toString()) {
            'finance' => $see['finance'],
            'attendance-trend' => $see['attendance'],
            'fee-trend' => $see['fees'],
        }, 403);
        $classIds = $this->isTeacherOnly($user) ? $this->teacherClassIds($user, $dashboard, $staffPortal) : [];

        return match ($request->string('widget')->toString()) {
            'finance' => response()->json($dashboard->finance($request->integer('months', 6))),
            'attendance-trend' => response()->json($dashboard->attendanceTrend($request->integer('days', 7), $classIds)),
            'fee-trend' => response()->json($dashboard->feeCollectionTrend($request->integer('days', 14))),
        };
    }

    /**
     * A Teacher with no other admin role sees only their own classes'
     * figures — Admin/Super Admin/Accountant/etc. keep the school-wide view.
     * hasRole('teacher') alone isn't enough: a Super Admin given the Teacher
     * role for convenience must still see everything, so this only narrows
     * scope when Teacher is the user's ONLY relevant role.
     */
    private function isTeacherOnly(?User $user): bool
    {
        return (bool) ($user?->hasRole(Role::Teacher->value)
            && ! $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value, Role::Accountant->value]));
    }

    private function teacherClassIds(User $user, DashboardService $dashboard, StaffPortalService $staffPortal): array
    {
        $staff = $staffPortal->staffFor($user);

        return $staff ? $dashboard->teacherClassIds($staff) : [];
    }

    public function storeTodo(Request $request)
    {
        $request->validate(['title' => ['required', 'string', 'max:255']]);

        Todo::create([
            'user_id' => auth()->id(),
            'title' => $request->title,
            'position' => (int) Todo::where('user_id', auth()->id())->max('position') + 1,
        ]);

        return back();
    }

    public function toggleTodo(Todo $todo)
    {
        abort_unless($todo->user_id === auth()->id(), 403);
        $todo->update(['is_done' => ! $todo->is_done]);

        return back();
    }

    public function destroyTodo(Todo $todo)
    {
        abort_unless($todo->user_id === auth()->id(), 403);
        $todo->delete();

        return back();
    }
}
