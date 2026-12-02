<?php

namespace Modules\AcademicCore\Tests\Feature;

use App\Models\User;
use App\Notifications\StudentAtRisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\StudentRiskAlert;
use Modules\AcademicCore\Tests\Support\P10Fixtures;
use Modules\Attendance\Models\StudentAttendance;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/** `students:risk-scan`: tells the class teacher once per episode, however often it runs. */
class P10RiskScanTest extends TestCase
{
    use P10Fixtures, RefreshDatabase;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        // A class teacher for the test class + section.
        $this->teacher = User::create(['name' => 'Class Teacher', 'username' => 'class-teacher', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->teacher->assignRole('teacher');
    }

    private function assignClassTeacher(): void
    {
        $staff = Staff::query()->create([
            'user_id' => $this->teacher->id, 'staff_no' => 'T-1', 'first_name' => 'Class', 'last_name' => 'Teacher',
            'full_name' => 'Class Teacher', 'is_active' => true,
        ]);
        $slot = ClassTeacherAssignment::create($this->classAndSection() + ['is_active' => true]);
        $slot->teachers()->attach($staff->id);
    }

    private function criticalStudent(string $name = 'Long Absent', string $mobile = '0171000501')
    {
        $student = $this->child($name, $mobile);
        $this->attend($student, str_repeat('P', 13).str_repeat('A', 7));      // 7 absent days in a row = critical streak

        return $student;
    }

    private function scan(array $options = []): string
    {
        Artisan::call('students:risk-scan', $options);

        return Artisan::output();
    }

    public function test_the_class_teacher_is_notified_once_however_often_the_scan_runs(): void
    {
        $this->assignClassTeacher();
        $student = $this->criticalStudent();

        $this->scan();
        $this->scan();
        $this->scan();

        $notes = $this->teacher->notifications()->get();
        $this->assertCount(1, $notes, 'one notification, not one per run');
        $this->assertSame(StudentAtRisk::class, $notes->first()->type);
        $this->assertStringContainsString('Long Absent', $notes->first()->data['body']);
        $this->assertSame([$student->id], $notes->first()->data['students']);

        $alert = StudentRiskAlert::where('student_id', $student->id)->where('code', 'absent_streak')->firstOrFail();
        $this->assertNotNull($alert->notified_at);
        $this->assertNull($alert->cleared_at);
    }

    public function test_a_new_critical_student_is_announced_on_the_next_scan_but_the_old_one_is_not_repeated(): void
    {
        $this->assignClassTeacher();
        $first = $this->criticalStudent('First Critical', '0171000511');
        $this->scan();

        $second = $this->criticalStudent('Second Critical', '0171000512');
        $this->scan();
        $this->scan();

        $notes = $this->teacher->notifications()->get();
        $this->assertCount(2, $notes, 'one per new episode, never a repeat');
        $announced = $notes->map(fn ($n) => implode(',', $n->data['students']))->sort()->values()->all();
        $this->assertSame(collect([(string) $first->id, (string) $second->id])->sort()->values()->all(), $announced, 'each student was announced exactly once, on its own scan');
    }

    public function test_a_flag_that_clears_and_comes_back_is_a_new_episode(): void
    {
        $this->assignClassTeacher();
        $student = $this->criticalStudent();
        $this->scan();
        $this->assertCount(1, $this->teacher->notifications()->get());

        // The student comes back to school: yesterday and the days before are marked present.
        StudentAttendance::where('student_id', $student->id)->where('date', '>=', today()->subDays(7)->toDateString())->update(['status' => 'P']);
        $this->scan();
        $this->assertNotNull(StudentRiskAlert::where('student_id', $student->id)->where('code', 'absent_streak')->first()->cleared_at);

        // ... and stays away again.
        StudentAttendance::where('student_id', $student->id)->where('date', '>=', today()->subDays(7)->toDateString())->update(['status' => 'A']);
        $this->scan();
        $this->scan();

        $this->assertCount(2, $this->teacher->notifications()->get());
        $this->assertNull(StudentRiskAlert::where('student_id', $student->id)->where('code', 'absent_streak')->first()->cleared_at);
    }

    public function test_only_critical_flags_notify_a_warning_does_not(): void
    {
        $this->assignClassTeacher();
        $student = $this->child('Only A Warning');
        $this->attend($student, str_repeat('P', 17).'AAA');                   // streak of 3 = warning

        $this->assertArrayHasKey('absent_streak', $this->flagsByCode($student));
        $this->scan();

        $this->assertCount(0, $this->teacher->notifications()->get());
        $this->assertSame(0, StudentRiskAlert::count());
    }

    public function test_a_student_without_a_class_teacher_is_retried_until_one_is_assigned(): void
    {
        $student = $this->criticalStudent();

        $output = $this->scan();
        $this->assertStringContainsString('1 student(s) have no class teacher', $output);
        $this->assertNull(StudentRiskAlert::where('student_id', $student->id)->first()->notified_at);

        $this->assignClassTeacher();
        $this->scan();
        $this->scan();

        $this->assertCount(1, $this->teacher->notifications()->get());
        $this->assertNotNull(StudentRiskAlert::where('student_id', $student->id)->first()->notified_at);
    }

    public function test_dry_run_reports_without_saving_or_notifying(): void
    {
        $this->assignClassTeacher();
        $this->criticalStudent();

        $output = $this->scan(['--dry-run' => true]);

        $this->assertStringContainsString('Dry run', $output);
        $this->assertSame(0, StudentRiskAlert::count());
        $this->assertCount(0, $this->teacher->notifications()->get());

        $this->scan();
        $this->assertCount(1, $this->teacher->notifications()->get(), 'the real run still announces it');
    }

    public function test_the_command_is_registered_and_scheduled_daily(): void
    {
        $this->assertArrayHasKey('students:risk-scan', Artisan::all());

        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'students:risk-scan'));

        $this->assertCount(1, $events);
        $this->assertSame('30 6 * * *', $events->first()->expression);
    }
}
