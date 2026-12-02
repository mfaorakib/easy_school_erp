<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Access\Enums\Role;
use Modules\Access\Support\AccessGuard;
use Modules\Foundation\Models\BaseGroup;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\HumanResource\Support\Guards;

class StaffController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** Roles a staff member may hold (never student/parent). */
    private const STAFF_ROLES = [
        Role::Teacher, Role::Admin, Role::Accountant,
        Role::Receptionist, Role::Librarian, Role::Driver,
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view', only: ['index', 'show', 'profile', 'export']),
            new Middleware('permission:hr.create', only: ['create', 'store']),
            new Middleware('permission:hr.edit', only: ['edit', 'update']),
            new Middleware('permission:hr.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly StaffService $service) {}

    protected function trashModel(): string
    {
        return Staff::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->full_name ?: '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $staff = $this->scopeTrash(
            Staff::query()->with([
                'user' => fn ($q) => $q->withTrashed(),
                'user.roles',
                'designation',
                'department',
            ]),
            $request
        )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['full_name', 'staff_no', 'mobile', 'email']))
            ->when($request->filled('designation_id'), fn ($q) => $q->where('designation_id', $request->integer('designation_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('humanresource::staff.index', [
            'staff' => $staff,
            'designations' => Designation::orderBy('title')->pluck('title', 'id'),
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /** Same query as index(), minus pagination — every staff member, not just the current page. */
    public function export(string $format, TableExporter $exporter)
    {
        $staff = Staff::with(['user.roles', 'designation', 'department'])->orderByDesc('id')->get();

        $headers = [__('ui.name'), 'Role', 'Designation', 'Department', 'Mobile'];
        $rows = $staff->map(fn ($member) => [
            $member->displayName(),
            $member->user?->getRoleNames()->first(),
            optional($member->designation)->title,
            optional($member->department)->name,
            $member->mobile,
        ])->all();

        return match ($format) {
            'csv' => $exporter->csv(__('ui.staff'), $headers, $rows),
            'excel' => $exporter->excel(__('ui.staff'), $headers, $rows),
            'pdf' => $exporter->pdf(__('ui.staff'), $headers, $rows),
            default => abort(404),
        };
    }

    /** The old `/hr/staff/{id}/profile` address now lives at `/hr/staff/{id}`. */
    public function profile(Staff $staff)
    {
        return redirect()->route('hr.staff.show', $staff);
    }

    /**
     * The consolidated "everything about this staff member" profile: a tabbed page (employment, classes
     * and routine, teaching log, earnings, attendance, leave, evaluations, documents, history) for a CHOSEN
     * academic year (defaults to the running one). The year picker never touches the system-wide active year.
     * Built by StaffProfileController; this route keeps the `hr.view` permission.
     */
    public function show(Request $request, Staff $staff)
    {
        return app(StaffProfileController::class)->show($request, $staff);
    }

    public function create()
    {
        return view('humanresource::staff.form', $this->formData(new Staff));
    }

    public function store(Request $request)
    {
        $this->service->create($this->validated($request));

        return redirect()->route('hr.staff.index')->with('status', __('a2.staff_added'));
    }

    public function edit(Staff $staff)
    {
        $this->guardAccount($staff);

        return view('humanresource::staff.form', $this->formData($staff));
    }

    public function update(Request $request, Staff $staff)
    {
        $this->guardAccount($staff);

        $data = $this->validated($request, $staff);
        $oldPhoto = $staff->photo;

        $this->service->update($staff, $data);

        if (! empty($data['photo']) && $oldPhoto && $oldPhoto !== $data['photo'] && str_starts_with($oldPhoto, 'staff/')) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('hr.staff.index')->with('status', __('a2.staff_updated'));
    }

    public function destroy(Staff $staff)
    {
        $this->guardAccount($staff);

        if ($blocked = $this->deleteBlocker($staff)) {
            return back()->with('error', $blocked);
        }

        $this->service->delete($staff);

        return back()->with('status', __('kit.trashed', ['name' => $staff->full_name]));
    }

    /** Bulk delete keeps the single-delete rules, and trashes the login account with the staff record. */
    protected function bulkDelete(Model $model): void
    {
        // Same rules as a single delete: not yourself, and not a super admin's account unless you are one.
        if ($this->deleteBlocker($model) || ($model->user && ! AccessGuard::canManageUser(auth()->user(), $model->user))) {
            return;
        }

        $this->service->delete($model);
    }

    /** You can't remove the account you are signed in with. */
    private function deleteBlocker(Staff $staff): ?string
    {
        return $staff->user_id && $staff->user_id === auth()->id() ? __('a2.cannot_delete_self') : null;
    }

    /**
     * A permanent delete cascades to the person's payroll rows (salary, payslips,
     * advances). Money records are never removed by a delete, so refuse while any exist.
     */
    protected function beforeForceDelete(Model $model): void
    {
        foreach (['payslips', 'staff_salaries', 'salary_advances'] as $table) {
            if (DB::table($table)->where('staff_id', $model->getKey())->exists()) {
                throw Guards::inUse("staff {$model->getKey()} has {$table}");
            }
        }

        if ($model->photo && str_starts_with($model->photo, 'staff/')) {
            Storage::disk('public')->delete($model->photo);
        }
    }

    private function formData(Staff $staff): array
    {
        $genderGroup = BaseGroup::where('slug', 'gender')->first();

        return [
            'staff' => $staff,
            'designations' => Designation::where('is_active', true)->orderBy('title')->pluck('title', 'id'),
            'departments' => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'genders' => $genderGroup ? $genderGroup->setups()->pluck('name', 'id') : collect(),
            'roles' => collect($this->grantableRoles($staff))->mapWithKeys(fn (Role $r) => [$r->value => $r->label()]),
            'currentRole' => $staff->user?->getRoleNames()->first(),
        ];
    }

    /**
     * The staff form must not be a back door around the user-management rules (QA PE-1): only the
     * roles the signed-in user may hand out are offered and accepted, and the role a person already
     * holds stays selectable so an unrelated edit does not silently change it.
     *
     * @return list<Role>
     */
    private function grantableRoles(?Staff $staff = null): array
    {
        $actor = auth()->user();
        $current = $staff?->user?->getRoleNames()->first();

        return array_values(array_filter(self::STAFF_ROLES, function (Role $r) use ($actor, $current) {
            if ($r->value === $current) {
                return true;
            }
            $role = \Spatie\Permission\Models\Role::where('name', $r->value)->first();

            return $role && AccessGuard::canAssignRole($actor, $role);
        }));
    }

    /** Only a super admin may open, change or remove the login account of a super admin. */
    private function guardAccount(Staff $staff): void
    {
        abort_if($staff->user && ! AccessGuard::canManageUser(auth()->user(), $staff->user), 403);
    }

    /**
     * Shared by store() and update(). `$staff` is the row being edited (null on
     * create) so the mobile/email uniqueness check can skip that staff member's
     * own user account — without it, saving an unchanged edit form would fail
     * against its own values.
     */
    private function validated(Request $request, ?Staff $staff = null): array
    {
        $ownUserId = $staff?->user_id;

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'role' => ['required', 'string', Rule::in(array_map(fn (Role $r) => $r->value, $this->grantableRoles($staff)))],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'email' => ['nullable', 'email', 'max:120', Rule::unique('users', 'email')->ignore($ownUserId)],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, Rule::unique('users', 'username')->ignore($ownUserId)],
            'date_of_birth' => ['nullable', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            // Joining can't come before the person was born, nor leaving before joining.
            'date_of_joining' => ['nullable', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today',
                Rule::when($request->filled('date_of_birth'), ['after_or_equal:date_of_birth'])],
            // A leaving date is recorded when it happens or announced shortly before — never 2090.
            'leaving_date' => ['nullable', 'date', 'before_or_equal:'.now()->addYear()->toDateString(),
                Rule::when($request->filled('date_of_joining'), ['after_or_equal:date_of_joining'])],
            'qualification' => ['nullable', 'string', 'max:200'],
            'current_address' => ['nullable', 'string', 'max:500'],
            // decimal(12,2) column: cap it so a typo can't reach the database out of range (a 500).
            'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'email.unique' => __('a2.login_taken'),
            'mobile.unique' => __('a2.login_taken'),
        ]);

        // A checkbox that is unchecked is simply absent from the request, so `sometimes`
        // above would leave `is_active` missing on an edit and StaffService::attributes()
        // would then default it back to true. Force it explicitly so unchecked -> false.
        // (A brand-new staff member who arrives without the flag — an API/import caller, not the form,
        // which always posts it — is active, as the DB default says.)
        $data['is_active'] = ! $staff && ! $request->has('is_active') ? true : $request->boolean('is_active');

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('staff', 'public');
        } else {
            unset($data['photo']);
        }

        return $data;
    }
}
