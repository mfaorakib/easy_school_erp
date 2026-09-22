<?php

namespace Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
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

        return view('dashboard::index', [
            'viewMode'            => $isTeacherOnly ? 'teacher' : 'admin',
            'kpis'                => $dashboard->kpis(),
            'finance'             => $dashboard->finance(),
            'attendance'          => $dashboard->attendanceToday($classIds),
            'staffAttendance'     => $dashboard->staffAttendanceToday(),
            'attendanceTrend'     => $dashboard->attendanceTrend(7, $classIds),
            'feeCollectionTrend'  => $dashboard->feeCollectionTrend(),
            'studentsByClass'     => $dashboard->studentsByClass($classIds),
            'examResults'         => $dashboard->examResultDistribution(null, $classIds),
            'feeDueStatus'        => $dashboard->feeDueStatus($classIds),
            'notices'             => $dashboard->notices(),
            'events'              => $dashboard->upcomingEvents(),
            'activity'            => $dashboard->recentActivity(),
            'todos'               => Todo::forUser(auth()->id())->get(),
        ]);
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
        $classIds = $this->isTeacherOnly($user) ? $this->teacherClassIds($user, $dashboard, $staffPortal) : [];

        return match ($request->string('widget')->toString()) {
            'finance'          => response()->json($dashboard->finance($request->integer('months', 6))),
            'attendance-trend' => response()->json($dashboard->attendanceTrend($request->integer('days', 7), $classIds)),
            'fee-trend'        => response()->json($dashboard->feeCollectionTrend($request->integer('days', 14))),
        };
    }

    /**
     * A Teacher with no other admin role sees only their own classes'
     * figures — Admin/Super Admin/Accountant/etc. keep the school-wide view.
     * hasRole('teacher') alone isn't enough: a Super Admin given the Teacher
     * role for convenience must still see everything, so this only narrows
     * scope when Teacher is the user's ONLY relevant role.
     */
    private function isTeacherOnly(?\App\Models\User $user): bool
    {
        return (bool) ($user?->hasRole(Role::Teacher->value)
            && ! $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value, Role::Accountant->value]));
    }

    private function teacherClassIds(\App\Models\User $user, DashboardService $dashboard, StaffPortalService $staffPortal): array
    {
        $staff = $staffPortal->staffFor($user);

        return $staff ? $dashboard->teacherClassIds($staff) : [];
    }

    public function storeTodo(Request $request)
    {
        $request->validate(['title' => ['required', 'string', 'max:255']]);

        Todo::create([
            'user_id'  => auth()->id(),
            'title'    => $request->title,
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
