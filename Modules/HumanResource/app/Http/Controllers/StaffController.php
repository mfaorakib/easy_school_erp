<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Access\Enums\Role;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\BaseGroup;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\LeaveApplication;
use Modules\Payroll\Models\Payslip;

class StaffController extends Controller implements HasMiddleware
{
    /** Roles a staff member may hold (never student/parent). */
    private const STAFF_ROLES = [
        Role::Teacher, Role::Admin, Role::Accountant,
        Role::Receptionist, Role::Librarian, Role::Driver,
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view', only: ['index', 'show', 'export']),
            new Middleware('permission:hr.create', only: ['create', 'store']),
            new Middleware('permission:hr.edit', only: ['edit', 'update']),
            new Middleware('permission:hr.delete', only: ['destroy']),
        ];
    }

    public function __construct(private readonly StaffService $service) {}

    public function index()
    {
        $staff = Staff::with(['user.roles', 'designation', 'department'])->orderByDesc('id')->paginate(20);

        return view('humanresource::staff.index', compact('staff'));
    }

    /** Same query as index(), minus pagination — every staff member, not just the current page. */
    public function export(string $format, TableExporter $exporter)
    {
        $staff = Staff::with(['user.roles', 'designation', 'department'])->orderByDesc('id')->get();

        $headers = [__('ui.name'), 'Role', 'Designation', 'Department', 'Mobile'];
        $rows = $staff->map(fn ($member) => [
            $member->displayName(),
            optional($member->user)->getRoleNames()->first(),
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

    /**
     * The consolidated "everything about this staff member" profile —
     * employment info, attendance, payslip history, and leave history for a
     * CHOSEN academic year (defaults to the currently-active one). Like the
     * Student profile, the year picker never touches the system-wide active
     * year — everything here is queried explicitly for the chosen year, so
     * it can never affect what any other admin sees at the same time.
     *
     * staff_attendances has no academic_year_id column (unlike
     * student_attendances), so its year filter uses the AcademicYear's own
     * start_date/end_date range instead.
     */
    public function show(Request $request, Staff $staff)
    {
        $staff->load(['designation', 'department', 'user']);

        $academicYears = AcademicYear::orderByDesc('start_date')->get();
        $yearId = $request->integer('year') ?: optional(AcademicYear::current())->id;
        $year = $academicYears->firstWhere('id', $yearId) ?? AcademicYear::current();

        $attendance = $year
            ? StaffAttendance::where('staff_id', $staff->id)
                ->whereBetween('date', [$year->start_date, $year->end_date])
                ->orderBy('date')
                ->get()
            : collect();
        $attendanceSummary = $attendance->groupBy(fn ($a) => $a->status instanceof \BackedEnum ? $a->status->value : $a->status)->map->count();

        $payslips = $year
            ? Payslip::allYears()
                ->where('staff_id', $staff->id)
                ->where('academic_year_id', $year->id)
                ->orderBy('period')
                ->get()
            : collect();

        $leaveApplications = $year
            ? LeaveApplication::allYears()
                ->where('staff_id', $staff->id)
                ->where('academic_year_id', $year->id)
                ->with('type')
                ->latest('from_date')
                ->get()
            : collect();

        // Resolved here rather than in the Blade template, which used to run
        // this query itself. Matching on the English display name means a
        // school that renames or translates the template loses the button
        // silently, so fall back to the slug-ish name too.
        $appointmentTemplateId = CertificateTemplate::query()
            ->whereIn('name', ['Appointment Letter', 'appointment_letter'])
            ->value('id');

        return view('humanresource::staff.show', compact(
            'staff', 'academicYears', 'year',
            'attendance', 'attendanceSummary', 'payslips', 'leaveApplications',
            'appointmentTemplateId',
        ));
    }

    public function create()
    {
        return view('humanresource::staff.form', $this->formData(new Staff));
    }

    public function store(Request $request)
    {
        $this->service->create($this->validated($request));

        return redirect()->route('hr.staff.index')->with('status', 'Staff member added.');
    }

    public function edit(Staff $staff)
    {
        return view('humanresource::staff.form', $this->formData($staff));
    }

    public function update(Request $request, Staff $staff)
    {
        $this->service->update($staff, $this->validated($request, $staff));

        return redirect()->route('hr.staff.index')->with('status', 'Staff member updated.');
    }

    public function destroy(Staff $staff)
    {
        $this->service->delete($staff);

        return redirect()->route('hr.staff.index')->with('status', 'Staff member removed.');
    }

    private function formData(Staff $staff): array
    {
        $genderGroup = BaseGroup::where('slug', 'gender')->first();

        return [
            'staff' => $staff,
            'designations' => Designation::where('is_active', true)->orderBy('title')->get(),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
            'genders' => $genderGroup ? $genderGroup->setups()->get() : collect(),
            'roles' => self::STAFF_ROLES,
            'currentRole' => $staff->user?->getRoleNames()->first(),
        ];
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
            'role' => ['required', 'string'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'email' => ['nullable', 'email', 'max:120', Rule::unique('users', 'email')->ignore($ownUserId)],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, Rule::unique('users', 'username')->ignore($ownUserId)],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            // Joining can't come before the person was born, nor leaving before joining.
            'date_of_joining' => ['nullable', 'date', 'before_or_equal:today',
                Rule::when($request->filled('date_of_birth'), ['after_or_equal:date_of_birth'])],
            'leaving_date' => ['nullable', 'date',
                Rule::when($request->filled('date_of_joining'), ['after_or_equal:date_of_joining'])],
            'qualification' => ['nullable', 'string', 'max:200'],
            'current_address' => ['nullable', 'string', 'max:500'],
            // decimal(12,2) column: cap it so a typo can't reach the database out of range (a 500).
            'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // A checkbox that is unchecked is simply absent from the request, so `sometimes`
        // above would leave `is_active` missing on an edit and StaffService::attributes()
        // would then default it back to true. Force it explicitly so unchecked -> false.
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
