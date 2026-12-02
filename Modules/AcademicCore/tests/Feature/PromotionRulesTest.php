<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\PromotionService;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * PR-1 / S-3: promotion must make sense (a later session, one class at a time, failed
 * students not moved up by accident), define "failed" by the latest exam, start with safe
 * defaults, and be reversible.
 */
class PromotionRulesTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $current;

    private AcademicYear $next;

    private AcademicYear $far;

    /** @var SchoolClass[] */
    private array $classes = [];

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $y = (int) date('Y');
        $this->current = AcademicYear::where('is_active', true)->firstOrFail();
        $this->next = AcademicYear::create(['title' => 'Next', 'year' => $y + 1, 'start_date' => ($y + 1).'-01-01', 'end_date' => ($y + 1).'-12-31', 'is_active' => false]);
        $this->far = AcademicYear::create(['title' => 'Far', 'year' => $y + 3, 'start_date' => ($y + 3).'-01-01', 'end_date' => ($y + 3).'-12-31', 'is_active' => false]);

        foreach ([6, 7, 8, 9, 10] as $n) {
            $this->classes[$n] = SchoolClass::create(['name' => "Class {$n}", 'position' => $n, 'is_active' => true]);
        }
        $this->section = Section::create(['name' => 'A', 'is_active' => true]);

        // The target sessions need their own copies of the classes and sections.
        foreach ([$this->next, $this->far] as $year) {
            $this->post('/foundation/academic-years/'.$year->id.'/copy-structure', ['from_year_id' => $this->current->id])->assertSessionHasNoErrors();
        }
    }

    private function admit(string $name, int $classNo = 6): int
    {
        return app(StudentAdmissionService::class)->admit([
            'first_name' => $name, 'class_id' => $this->classes[$classNo]->id, 'section_id' => $this->section->id,
        ])->id;
    }

    private function makeResult(int $studentId, bool $pass, string $exam): void
    {
        $e = Exam::create(['name' => $exam, 'is_active' => true]);
        ExamResult::create([
            'exam_id' => $e->id, 'student_id' => $studentId, 'class_id' => $this->classes[6]->id, 'section_id' => $this->section->id,
            'total_marks' => $pass ? 80 : 10, 'total_full_mark' => 100, 'gpa' => $pass ? 5 : 0, 'grade' => $pass ? 'A+' : 'F',
            'is_pass' => $pass, 'position' => 1, 'academic_year_id' => $this->current->id,
        ]);
    }

    private function promote(array $ids, ?AcademicYear $year = null, int $toClassNo = 7, array $extra = [])
    {
        return $this->post('/academic/promotion', $extra + [
            'to_year_id' => ($year ?? $this->next)->id,
            'to_class_id' => $this->classes[$toClassNo]->id,
            'to_section_id' => $this->section->id,
            'student_ids' => $ids,
        ]);
    }

    public function test_promoting_inside_the_current_session_is_refused(): void
    {
        $id = $this->admit('Same year');

        $this->promote([$id], $this->current, 6)->assertSessionHasErrors('to_year_id');
        $this->promote([$id], $this->current, 7)->assertSessionHasErrors('to_year_id');

        $this->assertFalse((bool) StudentRecord::where('student_id', $id)->firstOrFail()->is_promote);
    }

    public function test_a_class_cannot_be_skipped_or_moved_down(): void
    {
        $id = $this->admit('Jumper', 6);

        $this->promote([$id], $this->next, 10)->assertSessionHasErrors('to_class_id');
        $this->promote([$id], $this->next, 8)->assertSessionHasErrors('to_class_id');

        $high = $this->admit('Senior', 8);
        $this->promote([$high], $this->next, 6)->assertSessionHasErrors('to_class_id');

        $this->assertSame(0, StudentRecord::allYears()->where('academic_year_id', $this->next->id)->count());
    }

    public function test_the_next_class_and_a_repeat_of_the_same_class_are_both_allowed(): void
    {
        $up = $this->admit('Up', 6);
        $this->promote([$up], $this->next, 7)->assertSessionHasNoErrors();

        $stay = $this->admit('Stay', 6);
        $this->promote([$stay], $this->next, 6)->assertSessionHasNoErrors();

        $this->assertSame(2, StudentRecord::allYears()->where('academic_year_id', $this->next->id)->count());
    }

    public function test_a_student_who_failed_is_not_moved_up_unless_the_operator_says_so(): void
    {
        $failed = $this->admit('Failer');
        $this->makeResult($failed, false, 'Final');

        $this->promote([$failed], $this->next, 7)->assertSessionHasErrors('student_ids');
        $this->assertSame(0, StudentRecord::allYears()->where('academic_year_id', $this->next->id)->count());

        // Repeating the class is fine, and so is moving up once the override is ticked.
        $this->promote([$failed], $this->next, 6)->assertSessionHasNoErrors();
        $this->assertSame('F', StudentPromotion::where('student_id', $failed)->firstOrFail()->result_status);

        $other = $this->admit('Grace');
        $this->makeResult($other, false, 'Final');
        $this->promote([$other], $this->next, 7, ['include_failed' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, StudentRecord::allYears()->where('student_id', $other)->where('academic_year_id', $this->next->id)->count());
    }

    public function test_failing_the_first_term_but_passing_the_annual_exam_counts_as_passed(): void
    {
        $id = $this->admit('Late bloomer');
        $this->makeResult($id, false, 'Term 1');
        $this->makeResult($id, true, 'Annual');
        $none = $this->admit('Not marked');

        $outcomes = app(PromotionService::class)->outcomes([$id, $none]);

        $this->assertSame('P', $outcomes[$id]['status']);
        $this->assertSame('Annual', $outcomes[$id]['exam']);
        $this->assertSame('N', $outcomes[$none]['status'], 'no result is not the same as a pass');
    }

    public function test_the_promotion_screen_defaults_to_the_next_session_and_ticks_only_those_who_passed(): void
    {
        $passed = $this->admit('Passer');
        $failed = $this->admit('Failer');
        $none = $this->admit('Unmarked');
        $this->makeResult($passed, true, 'Final');
        $this->makeResult($failed, false, 'Final');

        $response = $this->get('/academic/promotion?from_class='.$this->classes[6]->id.'&from_section='.$this->section->id)->assertOk();

        $response->assertViewHas('defaultYear', $this->next->id);   // not the furthest session
        $response->assertViewHas('defaultClass', $this->classes[7]->id);
        $response->assertSee('Passed')->assertSee('Failed')->assertSee('No result');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/value="'.$passed.'"[^>]*data-check-row[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$failed.'"[^>]*data-check-row[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$none.'"[^>]*data-check-row[^>]*checked/', $html);
    }

    public function test_a_promotion_can_be_undone_and_the_student_returns_to_the_old_class(): void
    {
        $id = $this->admit('Undo me');
        $this->promote([$id], $this->next, 7)->assertSessionHasNoErrors();

        $promotion = StudentPromotion::where('student_id', $id)->firstOrFail();
        $this->assertTrue((bool) StudentRecord::allYears()->where('student_id', $id)->where('academic_year_id', $this->current->id)->firstOrFail()->is_promote);

        $this->post('/academic/promotion/'.$promotion->id.'/undo')->assertSessionHasNoErrors();

        $this->assertSoftDeleted($promotion);
        $this->assertSame(0, StudentRecord::allYears()->where('student_id', $id)->where('academic_year_id', $this->next->id)->count());
        $old = StudentRecord::allYears()->where('student_id', $id)->where('academic_year_id', $this->current->id)->firstOrFail();
        $this->assertFalse((bool) $old->is_promote);

        // ...so the student can be promoted again.
        $this->promote([$id], $this->next, 7)->assertSessionHasNoErrors();
    }

    public function test_a_graduation_can_be_undone(): void
    {
        $id = $this->admit('Graduate', 10);
        $this->post('/academic/promotion/graduate', ['student_ids' => [$id]])->assertSessionHasNoErrors();
        $this->assertTrue((bool) StudentRecord::where('student_id', $id)->firstOrFail()->is_graduate);

        $promotion = StudentPromotion::where('student_id', $id)->firstOrFail();
        $this->post('/academic/promotion/'.$promotion->id.'/undo')->assertSessionHasNoErrors();

        $record = StudentRecord::where('student_id', $id)->firstOrFail();
        $this->assertFalse((bool) $record->is_graduate);
        $this->assertFalse((bool) $record->is_promote);
    }

    public function test_a_promotion_cannot_be_undone_once_the_new_session_holds_the_students_attendance(): void
    {
        $id = $this->admit('Busy');
        $this->promote([$id], $this->next, 7)->assertSessionHasNoErrors();
        StudentAttendance::create([
            'student_id' => $id, 'class_id' => $this->classes[7]->id, 'section_id' => $this->section->id,
            'academic_year_id' => $this->next->id, 'date' => $this->next->start_date, 'status' => 'P',
        ]);

        $promotion = StudentPromotion::where('student_id', $id)->firstOrFail();
        $this->post('/academic/promotion/'.$promotion->id.'/undo')->assertSessionHasErrors('promotion');

        $this->assertNotSoftDeleted($promotion);
        $this->assertSame(1, StudentRecord::allYears()->where('student_id', $id)->where('academic_year_id', $this->next->id)->count());
    }

    public function test_the_history_page_lists_promotions_numbered_and_offers_undo(): void
    {
        $id = $this->admit('Listed');
        $this->promote([$id], $this->next, 7);

        $this->get('/academic/promotion/history')->assertOk()
            ->assertViewHas('promotions', fn ($p) => $p->total() === 1)
            ->assertSee('Listed')
            ->assertSee('Undo');
    }
}
