<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\PromotionService;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Models\GradeScale;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * Closing one session and opening the next.
 *
 * Classes, sections, subjects, the grade scale and exam types are kept per session,
 * and nothing copied them: activating a new session left the school with no classes
 * at all, so nothing could be scheduled or promoted into it. Promotion also filed
 * students under the old session's class rows, enrolled students who were no longer
 * on the roll (a graduate could be put back into a class), and recorded no roll in
 * its audit trail.
 */
class SessionRolloverTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    private AcademicYear $current;

    private AcademicYear $next;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->current = AcademicYear::where('is_active', true)->firstOrFail();
        $this->placement = $this->classAndSection();

        Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        ExamType::create(['name' => 'Term', 'is_active' => true]);
        GradeScale::create(['name' => 'A+', 'gpa' => 5, 'mark_from' => 80, 'mark_upto' => 100]);

        $this->next = AcademicYear::create([
            'title' => 'Next Session', 'year' => (int) date('Y') + 1,
            'start_date' => ((int) date('Y') + 1).'-01-01', 'end_date' => ((int) date('Y') + 1).'-12-31', 'is_active' => false,
        ]);
    }

    private function admit(string $name): int
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->placement)->id;
    }

    private function inYear(string $model, int $yearId)
    {
        return $model::allYears()->where('academic_year_id', $yearId);
    }

    public function test_a_new_session_can_copy_the_structure_when_it_is_created(): void
    {
        $this->post('/foundation/academic-years', [
            'title' => 'Fresh', 'year' => (int) date('Y') + 2,
            'start_date' => ((int) date('Y') + 2).'-01-01', 'end_date' => ((int) date('Y') + 2).'-12-31',
            'copy_from_id' => $this->current->id,
        ])->assertSessionHasNoErrors();

        $fresh = AcademicYear::where('title', 'Fresh')->firstOrFail();

        $this->assertSame(1, $this->inYear(SchoolClass::class, $fresh->id)->count());
        $this->assertSame(1, $this->inYear(Section::class, $fresh->id)->count());
        $this->assertSame(1, $this->inYear(Subject::class, $fresh->id)->count());
        $this->assertSame(1, $this->inYear(ExamType::class, $fresh->id)->count());
        $this->assertSame(1, $this->inYear(GradeScale::class, $fresh->id)->count());
        $this->assertSame($this->current->id, $fresh->template_id);

        $copy = $this->inYear(SchoolClass::class, $fresh->id)->firstOrFail();
        $this->assertSame($this->placement['class_id'], (int) $copy->template_id);
    }

    public function test_an_existing_empty_session_can_be_filled_and_doing_it_twice_adds_nothing(): void
    {
        $this->assertSame(0, $this->inYear(SchoolClass::class, $this->next->id)->count());

        foreach ([1, 2] as $_) {
            $this->post('/foundation/academic-years/'.$this->next->id.'/copy-structure', ['from_year_id' => $this->current->id])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(1, $this->inYear(SchoolClass::class, $this->next->id)->count());
        $this->assertSame(1, $this->inYear(Subject::class, $this->next->id)->count());
        $this->assertSame(1, $this->inYear(GradeScale::class, $this->next->id)->count());
    }

    public function test_a_session_cannot_be_copied_into_itself(): void
    {
        $this->post('/foundation/academic-years/'.$this->current->id.'/copy-structure', ['from_year_id' => $this->current->id])
            ->assertSessionHasErrors('from_year_id');
    }

    public function test_promotion_enrols_into_the_next_sessions_own_class(): void
    {
        $student = $this->admit('Mover');
        $this->post('/foundation/academic-years/'.$this->next->id.'/copy-structure', ['from_year_id' => $this->current->id]);

        $this->post('/academic/promotion', [
            'to_year_id' => $this->next->id,
            'to_class_id' => $this->placement['class_id'],
            'to_section_id' => $this->placement['section_id'],
            'student_ids' => [$student],
        ])->assertSessionHasNoErrors();

        $record = StudentRecord::allYears()->where('student_id', $student)->where('academic_year_id', $this->next->id)->firstOrFail();
        $nextClass = $this->inYear(SchoolClass::class, $this->next->id)->firstOrFail();

        $this->assertSame($nextClass->id, $record->class_id, 'must be the next session\'s class, not the old session\'s row');
        $this->assertNotSame($this->placement['class_id'], $record->class_id);

        $audit = StudentPromotion::where('student_id', $student)->firstOrFail();
        $this->assertSame($record->roll_no, $audit->current_roll_no, 'the audit trail records the roll the student was given');
    }

    public function test_promotion_into_a_session_with_no_classes_is_refused_plainly(): void
    {
        $student = $this->admit('Stuck');

        $this->post('/academic/promotion', [
            'to_year_id' => $this->next->id,
            'to_class_id' => $this->placement['class_id'],
            'to_section_id' => $this->placement['section_id'],
            'student_ids' => [$student],
        ])->assertSessionHasErrors('to_year_id');

        $this->assertSame(0, StudentRecord::allYears()->where('academic_year_id', $this->next->id)->count());
        $this->assertFalse((bool) StudentRecord::where('student_id', $student)->firstOrFail()->is_promote);
    }

    public function test_a_student_who_is_no_longer_on_the_roll_cannot_be_promoted_again(): void
    {
        $student = $this->admit('Graduate');
        $this->post('/academic/promotion/graduate', ['student_ids' => [$student]])->assertSessionHasNoErrors();

        $this->post('/foundation/academic-years/'.$this->next->id.'/copy-structure', ['from_year_id' => $this->current->id]);
        $this->post('/academic/promotion', [
            'to_year_id' => $this->next->id,
            'to_class_id' => $this->placement['class_id'],
            'to_section_id' => $this->placement['section_id'],
            'student_ids' => [$student],
        ])->assertSessionHasErrors('student_ids');

        $this->assertSame(0, StudentRecord::allYears()->where('student_id', $student)->where('academic_year_id', $this->next->id)->count());

        $this->post('/academic/promotion/graduate', ['student_ids' => [$student]])->assertSessionHasErrors('student_ids');
    }

    public function test_enrolments_made_before_the_copy_are_moved_onto_the_new_classes(): void
    {
        // What promotion used to leave behind: a record in the new session pointing at the old session's class.
        $student = $this->admit('Early mover');
        app(PromotionService::class)->promote($this->current->id, $this->next->id, [[
            'student_id' => $student, 'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id'], 'result' => 'P',
        ]]);

        $this->post('/foundation/academic-years/'.$this->next->id.'/copy-structure', ['from_year_id' => $this->current->id]);

        $record = StudentRecord::allYears()->where('student_id', $student)->where('academic_year_id', $this->next->id)->firstOrFail();
        $nextClass = $this->inYear(SchoolClass::class, $this->next->id)->firstOrFail();
        $nextSection = $this->inYear(Section::class, $this->next->id)->firstOrFail();

        $this->assertSame($nextClass->id, $record->class_id);
        $this->assertSame($nextSection->id, $record->section_id);
    }

    public function test_the_promotion_list_marks_who_failed(): void
    {
        $failed = $this->admit('Failed');
        $this->admit('Passed');
        $exam = Exam::create(['name' => 'Final', 'is_active' => true]);
        ExamResult::create($this->placement + [
            'exam_id' => $exam->id, 'student_id' => $failed, 'total_marks' => 10, 'total_full_mark' => 100,
            'gpa' => 0, 'grade' => 'F', 'is_pass' => false, 'position' => 1, 'academic_year_id' => $this->current->id,
        ]);

        $this->get('/academic/promotion?from_class='.$this->placement['class_id'].'&from_section='.$this->placement['section_id'])
            ->assertOk()->assertSee('Failed');
    }
}
