<?php

namespace Modules\Attendance\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\Models\StudentAttendance;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Tests\TestCase;

/**
 * QA ATT-1: the staff sheet answered an unknown staff id with a 500 while the student sheet
 * quietly saved "0 students". Both now skip an id that is not on the roster, say so, and
 * refuse a sheet where nothing is valid; and both refuse absurd dates.
 */
class AttendanceSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function staff(string $name = 'Karim', string $mobile = '01711000444'): Staff
    {
        return app(StaffService::class)->create(['first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true]);
    }

    public function test_an_unknown_staff_id_is_a_field_error_not_a_500_and_a_mixed_sheet_saves_the_valid_rows(): void
    {
        $s = $this->staff();

        $this->post(route('attendance.staff.store'), ['date' => date('Y-m-d'), 'status' => [999999 => 'P']])
            ->assertSessionHasErrors('status');
        $this->assertSame(0, StaffAttendance::count());

        $this->post(route('attendance.staff.store'), ['date' => date('Y-m-d'), 'status' => [$s->id => 'A', 999999 => 'P']])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertSame(1, StaffAttendance::count());
        $this->assertSame('A', StaffAttendance::firstOrFail()->status->value);

        // Saving again edits the row, it does not duplicate it.
        $this->post(route('attendance.staff.store'), ['date' => date('Y-m-d'), 'status' => [$s->id => 'P']])->assertSessionHasNoErrors();
        $this->assertSame(1, StaffAttendance::count());
        $this->assertSame('P', StaffAttendance::firstOrFail()->status->value);
    }

    public function test_an_inactive_or_deleted_staff_member_is_not_on_the_roster(): void
    {
        $gone = $this->staff('Gone', '01711000445');
        $gone->update(['is_active' => false]);

        $this->post(route('attendance.staff.store'), ['date' => date('Y-m-d'), 'status' => [$gone->id => 'P']])->assertSessionHasErrors('status');
        $this->assertSame(0, StaffAttendance::count());
    }

    public function test_the_student_sheet_behaves_the_same_way(): void
    {
        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rahim'] + $placement);

        $this->post(route('attendance.student.store'), $placement + ['date' => date('Y-m-d'), 'status' => [999999 => 'P']])
            ->assertSessionHasErrors('status');
        $this->assertSame(0, StudentAttendance::count());

        $this->post(route('attendance.student.store'), $placement + ['date' => date('Y-m-d'), 'status' => [$student->id => 'P', 999999 => 'A']])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertSame(1, StudentAttendance::count());
    }

    public function test_a_future_or_ancient_date_is_refused_on_both_sheets(): void
    {
        $s = $this->staff();
        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rahim'] + $placement);

        foreach ([now()->addDay()->toDateString(), '2020-01-01', '1999-12-31'] as $bad) {
            $this->post(route('attendance.staff.store'), ['date' => $bad, 'status' => [$s->id => 'P']])->assertSessionHasErrors('date');
            $this->post(route('attendance.student.store'), $placement + ['date' => $bad, 'status' => [$student->id => 'P']])->assertSessionHasErrors('date');
        }
        $this->assertSame(0, StaffAttendance::count() + StudentAttendance::count());

        // Last week is fine.
        $this->post(route('attendance.staff.store'), ['date' => now()->subDays(6)->toDateString(), 'status' => [$s->id => 'P']])->assertSessionHasNoErrors();
        $this->assertSame(1, StaffAttendance::count());
    }

    public function test_the_sheets_render_and_clamp_a_silly_date_in_the_url(): void
    {
        $s = $this->staff('Visible');
        $placement = $this->classAndSection();
        app(StudentAdmissionService::class)->admit(['first_name' => 'Roll'] + $placement);

        $this->get(route('attendance.staff.index'))->assertOk()->assertSee('Visible')->assertSee('status['.$s->id.']', false);
        $this->get(route('attendance.staff.index', ['date' => '2090-01-01']))->assertOk()
            ->assertViewHas('date', date('Y-m-d'));
        $this->get(route('attendance.staff.index', ['date' => 'garbage']))->assertOk()->assertViewHas('date', date('Y-m-d'));
        $this->get(route('attendance.staff.index', ['date' => '1990-05-05']))->assertOk()
            ->assertViewHas('date', now()->subYear()->toDateString());

        $this->get(route('attendance.student.index'))->assertOk();
        $this->get(route('attendance.student.index', $placement))->assertOk()->assertSee('Roll');
    }

    public function test_only_people_who_may_mark_attendance_can_save_it(): void
    {
        $s = $this->staff();
        $this->actingAsRole('teacher');   // can mark students, not staff

        $this->post(route('attendance.staff.store'), ['date' => date('Y-m-d'), 'status' => [$s->id => 'P']])->assertForbidden();
        $this->get(route('attendance.staff.index'))->assertForbidden();
    }
}
