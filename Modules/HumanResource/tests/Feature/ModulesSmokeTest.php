<?php

namespace Modules\HumanResource\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\Shift;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Leave\Models\TeacherEvaluation;
use Tests\TestCase;

/**
 * Blade errors are invisible until a page is actually rendered: GET every index / create /
 * show / edit page of Attendance, Leave, HumanResource and StaffPortal as super-admin
 * (with data on the page, and again with the Trash tab open) and expect 200.
 */
class ModulesSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_of_the_four_modules_renders(): void
    {
        $this->seedCore();
        $admin = $this->actingAsRole('super-admin');

        $staff = app(StaffService::class)->create(['first_name' => 'Smoke', 'role' => 'teacher', 'mobile' => '01710000001', 'is_active' => true,
            'date_of_joining' => '2020-01-01']);
        Staff::create(['user_id' => $admin->id, 'first_name' => 'Admin', 'full_name' => 'Admin Staff', 'is_active' => true]);   // so the portal opens for this user
        $designation = Designation::create(['title' => 'Head', 'is_active' => true]);
        $department = Department::create(['name' => 'Science', 'is_active' => true]);
        $type = LeaveType::create(['name' => 'Casual', 'days_allowed' => 10, 'is_active' => true, 'for_students' => true]);
        $leave = LeaveApplication::create(['staff_id' => $staff->id, 'leave_type_id' => $type->id, 'from_date' => now()->addDay()->toDateString(),
            'to_date' => now()->addDays(2)->toDateString(), 'days' => 2, 'reason' => 'Trip', 'status' => 'pending']);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Kid'] + $this->classAndSection());
        $sl = StudentLeaveApplication::create(['student_id' => $student->id, 'leave_type_id' => $type->id, 'from_date' => now()->addDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(), 'days' => 1, 'reason' => 'Fever', 'status' => 'pending']);
        $shift = Shift::create(['name' => 'Morning', 'start_time' => '08:00', 'end_time' => '14:00', 'is_active' => true]);
        $evaluation = TeacherEvaluation::create(['staff_id' => $staff->id, 'term' => 'T1', 'evaluation_date' => now()->subDay()->toDateString(),
            'criteria' => [['name' => 'A', 'score' => 7]], 'total_score' => 7]);
        $resignation = ResignationApplication::create(['staff_id' => $staff->id, 'intended_last_day' => now()->addDays(10)->toDateString(),
            'reason' => 'Move', 'status' => 'pending']);

        $urls = [
            // Attendance
            route('attendance.staff.index'),
            route('attendance.student.index'),
            route('attendance.student.index', $this->classAndSection()),
            // HumanResource
            route('hr.staff.index'), route('hr.staff.create'), route('hr.staff.show', $staff), route('hr.staff.edit', $staff),
            route('hr.designations.index'), route('hr.designations.create'), route('hr.designations.show', $designation), route('hr.designations.edit', $designation),
            route('hr.departments.index'), route('hr.departments.create'), route('hr.departments.show', $department), route('hr.departments.edit', $department),
            route('hr.resignations.index'), route('hr.resignations.create'), route('hr.resignations.show', $resignation), route('hr.resignations.edit', $resignation),
            // Leave
            route('leave.types.index'), route('leave.types.create'), route('leave.types.show', $type), route('leave.types.edit', $type),
            route('leave.applications.index'), route('leave.applications.create'), route('leave.applications.show', $leave), route('leave.applications.edit', $leave),
            route('leave.approvals.index'), route('leave.approvals.show', $leave),
            route('leave.balance'), route('leave.balance', ['staff_id' => $staff->id]),
            route('leave.evaluations.index'), route('leave.evaluations.create'), route('leave.evaluations.show', $evaluation), route('leave.evaluations.edit', $evaluation),
            route('leave.shifts.index'), route('leave.shifts.create'), route('leave.shifts.show', $shift), route('leave.shifts.edit', $shift),
            route('leave.shifts.assign'), route('leave.shifts.assign.edit', $staff),
            route('leave.student.index'), route('leave.student.show', $sl), route('leave.student.edit', $sl),
            // StaffPortal (the admin has a Staff row)
            route('staffportal.dashboard'), route('staffportal.payslips.index'), route('staffportal.attendance.index'),
            route('staffportal.advances.index'), route('staffportal.advances.create'),
            route('staffportal.resignation.index'), route('staffportal.resignation.create'),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        // Every list again with its Trash tab open, and with a search term.
        foreach ([
            'hr.staff.index', 'hr.designations.index', 'hr.departments.index', 'hr.resignations.index',
            'leave.types.index', 'leave.applications.index', 'leave.evaluations.index', 'leave.shifts.index', 'leave.student.index',
        ] as $name) {
            $this->get(route($name, ['trashed' => 1]))->assertOk();
            $this->get(route($name, ['q' => 'zzz-nothing']))->assertOk();
        }
    }
}
