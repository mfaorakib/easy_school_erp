<?php

namespace Modules\Examination\Tests\Feature;

use App\Core\Support\Context;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Models\Mark;
use Modules\Examination\Services\ExamResultService;
use Tests\TestCase;

/**
 * Exam types, the schedule form, marks entry and result computation.
 *
 * Each of these was found by using the screens: a duplicate exam type saved,
 * a pass mark of 60 on a 50-mark paper saved (nobody could ever pass it),
 * marks typed beside a ticked "absent" were stored alongside it, and computing
 * results pulled in students who had been promoted out before the exam existed.
 */
class ExamRulesTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    private Exam $exam;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->placement = $this->classAndSection();
        $type = ExamType::create(['name' => 'Term', 'is_active' => true]);
        $this->exam = Exam::create(['name' => 'Mid Term', 'exam_type_id' => $type->id, 'is_active' => true]);
        $this->subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
    }

    private function schedule(float $full = 100, float $pass = 33): ExamSchedule
    {
        return ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id,
            'full_mark' => $full, 'pass_mark' => $pass,
        ]);
    }

    private function admit(string $name): int
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->placement)->id;
    }

    private function mark(int $studentId, float $marks, bool $absent = false): void
    {
        Mark::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'student_id' => $studentId,
            'marks_obtained' => $marks, 'is_absent' => $absent, 'academic_year_id' => Context::academicYearId(),
        ]);
    }

    private function promoteOut(int $studentId): void
    {
        StudentRecord::where('student_id', $studentId)->update(['is_promote' => true]);
    }

    public function test_a_duplicate_exam_type_is_rejected(): void
    {
        $this->post('/exam/types', ['name' => 'Term'])->assertSessionHasErrors('name');

        $this->assertSame(1, ExamType::where('name', 'Term')->count());
    }

    public function test_a_pass_mark_above_the_full_mark_is_rejected(): void
    {
        $sid = $this->subject->id;

        $this->post('/exam/schedules', $this->placement + [
            'exam_id' => $this->exam->id,
            'include' => [$sid => 1], 'full_mark' => [$sid => 50], 'pass_mark' => [$sid => 60],
        ])->assertSessionHasErrors("pass_mark.$sid");

        $this->assertSame(0, ExamSchedule::count());
    }

    public function test_a_zero_full_mark_is_rejected(): void
    {
        $sid = $this->subject->id;

        $this->post('/exam/schedules', $this->placement + [
            'exam_id' => $this->exam->id,
            'include' => [$sid => 1], 'full_mark' => [$sid => 0], 'pass_mark' => [$sid => 0],
        ])->assertSessionHasErrors("full_mark.$sid");
    }

    public function test_a_valid_schedule_still_saves(): void
    {
        $sid = $this->subject->id;

        $this->post('/exam/schedules', $this->placement + [
            'exam_id' => $this->exam->id,
            'include' => [$sid => 1], 'full_mark' => [$sid => 50], 'pass_mark' => [$sid => 17],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, ExamSchedule::count());
    }

    public function test_marks_typed_beside_a_ticked_absent_box_are_dropped(): void
    {
        $this->schedule();
        $studentId = $this->admit('Absentee');

        $this->post('/exam/marks', $this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id,
            'marks' => [$studentId => 30], 'absent' => [$studentId => 1],
        ])->assertSessionHasNoErrors();

        $mark = Mark::where('student_id', $studentId)->firstOrFail();
        $this->assertTrue((bool) $mark->is_absent);
        $this->assertEquals(0, $mark->marks_obtained);
    }

    public function test_compute_leaves_out_students_promoted_before_they_could_sit_the_exam(): void
    {
        $this->schedule();
        $live = $this->admit('Live');
        $sat = $this->admit('Sat then promoted');
        $never = $this->admit('Promoted first');

        $this->mark($live, 80);
        $this->mark($sat, 70);          // sat the exam, promoted afterwards: must stay in
        $this->promoteOut($sat);
        $this->promoteOut($never);      // left before the exam existed: must not be scored as absent

        $service = app(ExamResultService::class);
        $service->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $scored = ExamResult::where('exam_id', $this->exam->id)->pluck('student_id')->all();
        sort($scored);
        $expected = [$live, $sat];
        sort($expected);

        $this->assertSame($expected, $scored);
        $this->assertNotContains($never, $scored);
    }

    public function test_the_missing_marks_guard_does_not_ask_for_marks_nobody_can_enter(): void
    {
        $this->schedule();
        $live = $this->admit('Live');
        $never = $this->admit('Promoted first');
        $this->mark($live, 80);
        $this->promoteOut($never);

        $missing = app(ExamResultService::class)
            ->missingMarks($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $this->assertTrue($missing->isEmpty(), 'a promoted-out student who never sat the exam was reported as missing marks');
    }

    public function test_recomputing_an_old_exam_after_promotion_still_includes_those_who_sat_it(): void
    {
        $this->schedule();
        $a = $this->admit('A');
        $b = $this->admit('B');
        $this->mark($a, 90);
        $this->mark($b, 40);

        $service = app(ExamResultService::class);
        $service->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        // Year ends: the whole class is promoted, then results are recomputed.
        $this->promoteOut($a);
        $this->promoteOut($b);
        $count = $service->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $this->assertSame(2, $count);
    }
}
