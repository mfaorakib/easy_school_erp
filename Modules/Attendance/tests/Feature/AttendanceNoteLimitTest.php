<?php

namespace Modules\Attendance\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\Models\StudentAttendance;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/**
 * The attendance sheets' note box.
 *
 * Found by typing into the real sheets: the note column is a varchar(255), so a
 * longer note died with a 500 ("data too long") on both the student and the
 * staff sheet instead of being refused with a field error.
 */
class AttendanceNoteLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @return array{0:int, 1:array<string,int>} student id and its class/section */
    private function student(): array
    {
        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rahim'] + $placement);

        return [$student->id, $placement];
    }

    private function staffId(): int
    {
        $this->post('/hr/staff', ['first_name' => 'Karim', 'role' => 'teacher', 'mobile' => '01711000555'])
            ->assertSessionHasNoErrors();

        return Staff::firstOrFail()->id;
    }

    public function test_a_student_note_longer_than_the_column_is_a_field_error_not_a_500(): void
    {
        [$id, $placement] = $this->student();

        $this->post('/attendance/student', $placement + [
            'date' => date('Y-m-d'), 'status' => [$id => 'P'], 'note' => [$id => str_repeat('n', 256)],
        ])->assertSessionHasErrors("note.$id");

        $this->assertSame(0, StudentAttendance::count());
    }

    public function test_a_student_note_of_exactly_255_characters_saves(): void
    {
        [$id, $placement] = $this->student();

        $this->post('/attendance/student', $placement + [
            'date' => date('Y-m-d'), 'status' => [$id => 'A'], 'note' => [$id => str_repeat('n', 255)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(255, strlen(StudentAttendance::firstOrFail()->note));
    }

    public function test_a_staff_note_longer_than_the_column_is_a_field_error_not_a_500(): void
    {
        $id = $this->staffId();

        $this->post('/attendance/staff', [
            'date' => date('Y-m-d'), 'status' => [$id => 'P'], 'note' => [$id => str_repeat('n', 256)],
        ])->assertSessionHasErrors("note.$id");

        $this->assertSame(0, StaffAttendance::count());
    }

    public function test_a_staff_note_of_exactly_255_characters_saves(): void
    {
        $id = $this->staffId();

        $this->post('/attendance/staff', [
            'date' => date('Y-m-d'), 'status' => [$id => 'L'], 'note' => [$id => str_repeat('n', 255)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(255, strlen(StaffAttendance::firstOrFail()->note));
    }
}
