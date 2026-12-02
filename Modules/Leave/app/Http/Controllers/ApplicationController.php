<?php

namespace Modules\Leave\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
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
 *
 * The applicant may view, edit and withdraw (delete) their own application while
 * it is still pending. The Trash tab, restore, delete-forever and bulk actions are
 * for the people who administer leave (`leave.approve`) only — there is no separate
 * leave "delete" permission.
 */
class ApplicationController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:leave.view', only: ['index', 'show']),
            new Middleware('permission:leave.apply', only: ['create', 'store', 'edit', 'update', 'destroy']),
            new Middleware('permission:leave.approve', only: ['restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return LeaveApplication::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->activityLabel();
    }

    public function index(Request $request)
    {
        $manager = $this->managesAllLeave();

        // The Trash tab belongs to the administrators; for anyone else ?trashed=1 is ignored.
        if (! $manager) {
            $request->query->remove('trashed');
        }

        $status = $request->query('status');

        $applications = $this->scopeTrash(LeaveApplication::query()->with(['staff', 'type']), $request)
            ->unless($manager, fn ($q) => $q->where('staff_id', $this->ownStaffId()))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'type.name', 'reason']))
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('leave::applications.index', [
            'applications' => $applications,
            'manager' => $manager,
            'ownStaffId' => $this->ownStaffId(),
        ]);
    }

    public function show(LeaveApplication $application)
    {
        $this->authorizeStaff((int) $application->staff_id);

        $application->load(['staff', 'type', 'reviewer']);

        return view('leave::applications.show', ['application' => $application, 'review' => false]);
    }

    public function create()
    {
        return view('leave::applications.form', $this->formData(new LeaveApplication));
    }

    public function store(Request $request, LeaveService $leave)
    {
        $data = $this->validated($request);

        // Re-checked server-side: the dropdown above is not a security control,
        // a hand-crafted POST can still name any staff_id.
        $this->authorizeStaff((int) $data['staff_id']);

        $leave->apply($data);

        return redirect()->route('leave.applications.index')->with('status', __('a2.leave_submitted'));
    }

    public function edit(LeaveApplication $application)
    {
        $this->authorizeStaff((int) $application->staff_id);

        if (! $application->isPending()) {
            return redirect()->route('leave.applications.show', $application)->with('error', __('a2.leave_not_pending'));
        }

        return view('leave::applications.form', $this->formData($application));
    }

    public function update(Request $request, LeaveApplication $application, LeaveService $leave)
    {
        $this->authorizeStaff((int) $application->staff_id);

        $data = $this->validated($request, $application);
        $leave->updateApplication($application, $data);

        return redirect()->route('leave.applications.index')->with('status', __('a2.leave_updated'));
    }

    public function destroy(LeaveApplication $application)
    {
        $this->authorizeStaff((int) $application->staff_id);

        if (! $this->managesAllLeave() && ! $application->isPending()) {
            return back()->with('error', __('a2.leave_delete_pending_only'));
        }

        $application->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($application)]));
    }

    /** Admins' bulk delete: the single-delete rule needs no extra guard for them. */
    protected function bulkDelete(Model $model): void
    {
        $model->delete();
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

        abort_unless($staffId === $this->ownStaffId(), 403, __('a2.leave_own_only'));
    }

    private function formData(LeaveApplication $application): array
    {
        // A manager picks any active staff member; everyone else may only ever
        // pick themselves, so the select offers exactly one option.
        $staff = $this->managesAllLeave()
            ? Staff::where('is_active', true)->orderBy('full_name')->get()
            : Staff::where('id', $this->ownStaffId())->get();

        return [
            'application' => $application,
            'staff' => $staff->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]),
            'types' => LeaveType::active()->orderBy('name')
                ->get()->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->days_allowed.' '.__('ui.days').')']),
        ];
    }

    private function validated(Request $request, ?LeaveApplication $application = null): array
    {
        return $request->validate([
            // Fixed once filed — only a new application chooses a person.
            'staff_id' => $application ? ['nullable'] : ['required', 'integer', 'exists:staff,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            // How far back a start date may go is the service's rule (it lets an old request keep its start when edited).
            'from_date' => ['required', 'date', 'after_or_equal:2000-01-01'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date', 'before_or_equal:'.now()->addYear()->toDateString()],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
