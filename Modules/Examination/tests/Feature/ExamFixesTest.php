<?php

namespace Modules\Examination\Tests\Feature;

use App\Core\Support\Context;
use App\Support\TableExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\BoardRegistration;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Models\GradeScale;
use Modules\Examination\Models\Mark;
use Modules\Examination\Services\BoardService;
use Modules\Examination\Services\ExamResultService;
use Modules\Timetable\Models\Classroom;
use Tests\TestCase;

/**
 * Faults found by running a whole exam cycle through the screens: a subject could
 * not be ticked again after being unticked, a seat plan could not be made again
 * after being cleared, a removed board candidate could not be registered again, a
 * blank mark became a zero, 79.5% fell between two grades, and a graduated class
 * vanished from the board's data sheet.
 */
class ExamFixesTest extends TestCase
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

    private function admit(string $name): int
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->placement)->id;
    }

    private function schedule(float $full = 100, float $pass = 33): ExamSchedule
    {
        return ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id,
            'full_mark' => $full, 'pass_mark' => $pass,
        ]);
    }

    private function saveSchedule(bool $included): void
    {
        $sid = $this->subject->id;
        $body = $this->placement + ['exam_id' => $this->exam->id];

        if ($included) {
            $body += ['include' => [$sid => 1], 'full_mark' => [$sid => 100], 'pass_mark' => [$sid => 33]];
        }

        $this->post('/exam/schedules', $body)->assertSessionHasNoErrors();
    }

    // ---- exam schedule -------------------------------------------------------

    public function test_a_subject_can_be_ticked_again_after_being_unticked(): void
    {
        $this->saveSchedule(true);
        $this->saveSchedule(false);
        $this->assertSame(0, ExamSchedule::count());

        $this->saveSchedule(true);   // used to be a 500: the unique index still held the old row

        $this->assertSame(1, ExamSchedule::count());
        $this->assertSame(1, ExamSchedule::withTrashed()->count());
    }

    public function test_a_schedule_cannot_be_filed_against_a_deleted_class(): void
    {
        $sid = $this->subject->id;
        $class = SchoolClass::findOrFail($this->placement['class_id']);
        $class->delete();

        $this->post('/exam/schedules', $this->placement + [
            'exam_id' => $this->exam->id, 'include' => [$sid => 1], 'full_mark' => [$sid => 100], 'pass_mark' => [$sid => 33],
        ])->assertSessionHasErrors('class_id');
    }

    public function test_an_exam_name_cannot_be_used_twice_in_a_session(): void
    {
        $this->post('/exam/exams', ['name' => 'Mid Term', 'exam_type_id' => $this->exam->exam_type_id])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Exam::where('name', 'Mid Term')->count());
    }

    // ---- marks and results ---------------------------------------------------

    public function test_a_blank_mark_is_not_entered_rather_than_zero(): void
    {
        $this->schedule();
        $typed = $this->admit('Typed');
        $blank = $this->admit('Blank');

        $this->post('/exam/marks', $this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id,
            'marks' => [$typed => 55, $blank => ''],
        ])->assertSessionHasNoErrors();

        $this->assertNotNull(Mark::where('student_id', $typed)->first());
        $this->assertNull(Mark::where('student_id', $blank)->first(), 'a blank cell must not become a stored zero');

        // ...which is what lets computing results warn about the missing mark.
        $missing = app(ExamResultService::class)->missingMarks($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);
        $this->assertTrue($missing->has($blank));
        $this->assertFalse($missing->has($typed));
    }

    public function test_clearing_a_typed_mark_removes_it(): void
    {
        $this->schedule();
        $id = $this->admit('Changed mind');
        $payload = $this->placement + ['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id];

        $this->post('/exam/marks', $payload + ['marks' => [$id => 40]]);
        $this->assertNotNull(Mark::where('student_id', $id)->first());

        $this->post('/exam/marks', $payload + ['marks' => [$id => '']]);
        $this->assertNull(Mark::where('student_id', $id)->first());
    }

    public function test_a_practical_mark_without_a_theory_mark_is_rejected(): void
    {
        $this->subject->update(['has_practical' => true]);
        ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'full_mark' => 75, 'pass_mark' => 25,
            'practical_full_mark' => 25, 'practical_pass_mark' => 8,
        ]);
        $id = $this->admit('Half entered');

        $this->post('/exam/marks', $this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id,
            'marks' => [$id => ''], 'practical' => [$id => 20],
        ])->assertSessionHasErrors("marks.$id");
    }

    public function test_a_mark_between_two_grade_bands_still_gets_a_grade(): void
    {
        GradeScale::create(['name' => 'A+', 'gpa' => 5, 'mark_from' => 80, 'mark_upto' => 100]);
        GradeScale::create(['name' => 'A', 'gpa' => 4, 'mark_from' => 70, 'mark_upto' => 79]);
        GradeScale::create(['name' => 'F', 'gpa' => 0, 'mark_from' => 0, 'mark_upto' => 32]);

        // 79.5 sits in the gap between "70-79" and "80-100".
        $this->assertSame('A', GradeScale::forPercentage(79.5)?->name);
        $this->assertSame('A+', GradeScale::forPercentage(80)?->name);

        $this->schedule();
        $id = $this->admit('Gap');
        $this->post('/exam/marks', $this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'marks' => [$id => 79.5],
        ]);
        app(ExamResultService::class)->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $result = ExamResult::where('student_id', $id)->firstOrFail();
        $this->assertEquals(4.0, (float) $result->gpa);
        $this->assertTrue((bool) $result->is_pass);
    }

    public function test_the_tabulation_sheet_leaves_out_students_who_left_before_the_exam(): void
    {
        $this->schedule();
        $sat = $this->admit('Sat the exam');
        $gone = $this->admit('Left earlier');
        Mark::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'student_id' => $sat,
            'marks_obtained' => 60, 'academic_year_id' => Context::academicYearId(),
        ]);
        StudentRecord::where('student_id', $gone)->update(['is_promote' => true]);

        $sheet = app(ExamResultService::class)->tabulationSheet($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $ids = collect($sheet['rows'])->pluck('student.id')->all();
        $this->assertContains($sat, $ids);
        $this->assertNotContains($gone, $ids);
    }

    public function test_the_tabulation_route_rejects_a_non_numeric_class(): void
    {
        $this->get('/exam/tabulation-sheet/'.$this->exam->id.'/abc/1')->assertNotFound();
    }

    // ---- seat plan -----------------------------------------------------------

    private function room(string $no = 'R1', int $capacity = 10, bool $active = true): Classroom
    {
        return Classroom::create(['room_no' => $no, 'capacity' => $capacity, 'is_active' => $active]);
    }

    public function test_a_cleared_seat_plan_can_be_generated_again(): void
    {
        $this->schedule();
        $this->admit('Seated');
        $room = $this->room();
        $body = ['exam_id' => $this->exam->id, 'classroom_ids' => [$room->id], 'seats_per_bench' => 2];

        $this->post('/exam/seat-plan', $body)->assertSessionHasNoErrors();
        $this->delete('/exam/seat-plan/'.$this->exam->id)->assertRedirect();
        $this->assertSame(0, ExamSeatPlan::withTrashed()->count());

        $this->post('/exam/seat-plan', $body)->assertSessionHasNoErrors();   // used to be a 500
        $this->assertSame(1, ExamSeatPlan::count());
    }

    public function test_a_seat_plan_needs_a_schedule_and_distinct_active_rooms(): void
    {
        $this->admit('Nobody scheduled');
        $room = $this->room();
        $inactive = $this->room('Closed', 10, false);

        $this->post('/exam/seat-plan', ['exam_id' => $this->exam->id, 'classroom_ids' => [$room->id], 'seats_per_bench' => 1])
            ->assertSessionHasErrors('exam_id');

        $this->schedule();

        $this->post('/exam/seat-plan', ['exam_id' => $this->exam->id, 'classroom_ids' => [$room->id, $room->id], 'seats_per_bench' => 1])
            ->assertSessionHasErrors('classroom_ids.1');
        $this->post('/exam/seat-plan', ['exam_id' => $this->exam->id, 'classroom_ids' => [$inactive->id], 'seats_per_bench' => 1])
            ->assertSessionHasErrors('classroom_ids.0');
    }

    // ---- board candidates ----------------------------------------------------

    private function register(): void
    {
        $this->post('/exam/board/register-class', [
            'exam_type' => 'SSC', 'exam_year' => (int) date('Y'), 'class_id' => $this->placement['class_id'],
        ])->assertSessionHasNoErrors();
    }

    public function test_registering_a_board_class_needs_a_class(): void
    {
        $this->post('/exam/board/register-class', ['exam_type' => 'SSC', 'exam_year' => (int) date('Y')])
            ->assertSessionHasErrors('class_id');
    }

    public function test_a_removed_candidate_can_be_registered_again(): void
    {
        $this->admit('Candidate');
        $this->register();
        $registration = BoardRegistration::firstOrFail();
        $registration->update(['board_roll' => '260001']);

        $this->delete('/exam/board/'.$registration->id)->assertRedirect();
        $this->assertSame(0, BoardRegistration::count());

        $this->register();   // used to be a 500: the student/sitting unique index still held the row

        $this->assertSame(1, BoardRegistration::count());
        $this->assertSame($registration->id, BoardRegistration::firstOrFail()->id);
    }

    public function test_a_roll_from_a_removed_candidate_can_be_used_again(): void
    {
        $this->admit('One');
        $this->admit('Two');
        $this->register();
        [$first, $second] = BoardRegistration::orderBy('id')->get()->all();

        $this->put('/exam/board/'.$first->id, ['status' => 'registered', 'board_roll' => '777'])->assertSessionHasNoErrors();
        $this->delete('/exam/board/'.$first->id);

        $this->put('/exam/board/'.$second->id, ['status' => 'registered', 'board_roll' => '777'])
            ->assertSessionHasNoErrors();   // used to be a 500

        $this->assertSame('777', $second->fresh()->board_roll);
    }

    public function test_a_registration_number_cannot_be_shared_within_a_sitting(): void
    {
        $this->admit('One');
        $this->admit('Two');
        $this->register();
        [$first, $second] = BoardRegistration::orderBy('id')->get()->all();

        $this->put('/exam/board/'.$first->id, ['status' => 'pending', 'registration_no' => 'R-1'])->assertSessionHasNoErrors();
        $this->put('/exam/board/'.$second->id, ['status' => 'pending', 'registration_no' => 'R-1'])
            ->assertSessionHasErrors('registration_no');
    }

    public function test_an_unknown_board_name_is_rejected(): void
    {
        $this->admit('One');
        $this->register();
        $registration = BoardRegistration::firstOrFail();

        $this->put('/exam/board/'.$registration->id, ['status' => 'pending', 'board' => 'mars'])
            ->assertSessionHasErrors('board');
    }

    public function test_graduated_candidates_keep_their_class_on_the_data_sheet(): void
    {
        $id = $this->admit('Graduate');
        $this->register();
        StudentRecord::where('student_id', $id)->update(['is_promote' => true, 'is_graduate' => true]);

        $service = app(BoardService::class);
        $year = (int) date('Y');

        // Filtering by class used to return nobody once the class had graduated.
        $this->assertCount(1, $service->candidates('SSC', $year, $this->placement['class_id']));

        $row = $service->exportSheet('SSC', $year, $this->placement['class_id'])['rows'][0];
        $this->assertSame('Test Class', $row[7]);   // Class column
        $this->assertSame('A', $row[8]);            // Section column
    }

    public function test_a_deleted_exam_does_not_print_on_a_transcript(): void
    {
        $id = $this->admit('Transcript');
        $gone = Exam::create(['name' => 'Quiz', 'is_active' => true]);
        foreach ([$this->exam, $gone] as $exam) {
            ExamResult::create($this->placement + [
                'exam_id' => $exam->id, 'student_id' => $id, 'total_marks' => 50, 'total_full_mark' => 100,
                'gpa' => 2, 'grade' => 'C', 'is_pass' => true, 'position' => 1, 'academic_year_id' => Context::academicYearId(),
            ]);
        }
        $gone->delete();

        $data = app(BoardService::class)->transcript($id);

        $this->assertCount(1, $data['exams']);
        $this->assertSame('Mid Term', $data['exams'][0]['exam']);
    }

    public function test_an_exam_type_that_is_not_a_known_value_falls_back_to_ssc(): void
    {
        $this->get('/exam/board?exam_type[]=x')->assertOk();
        $this->get('/exam/board?exam_type=%3Cscript%3E')->assertOk();
    }

    // ---- export --------------------------------------------------------------

    public function test_spreadsheet_formulas_in_an_export_are_neutralised(): void
    {
        $exporter = new TableExporter;
        $rows = [['=HYPERLINK("http://x")', '+1+1', '-5', '@SUM(1)', '-1+1', 'plain', '+8801700000000']];

        ob_start();
        $exporter->csv('Check', ['Name', 'B', 'C', 'D', 'E', 'F', 'G'], $rows)->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM(1)", $csv);
        $this->assertStringContainsString("'-1+1", $csv);
        $this->assertStringContainsString('plain', $csv);
        // Real numbers keep their sign.
        $this->assertStringContainsString(',-5,', $csv);
        $this->assertStringNotContainsString("'-5", $csv);

        $html = $exporter->excel('Check', ['Name'], [['=1+1']])->getContent();
        $this->assertStringContainsString('&#039;=1+1', $html);   // the apostrophe is HTML-escaped in the .xls table
    }
}
