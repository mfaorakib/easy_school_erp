<?php

namespace Modules\Examination\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\BoardRegistration;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Models\GradeScale;
use Modules\Examination\Models\Mark;
use Modules\Examination\Services\BoardService;
use Modules\Examination\Services\ExamResultService;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\Classroom;
use Tests\TestCase;

/**
 * UI-kit conversion of the Examination module (soft delete + trash + pagination on every list)
 * and the QA fixes that came with it: E-1/A-2 hidden compute button, E-3 subject-teacher limit on
 * marks entry, E-4 schedule subjects, E-7 tied positions, BD-1 board class/exam-type + candidate
 * removal, VAL-1 numeric bounds.
 */
class ExamKitTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    private Exam $exam;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');

        $this->placement = $this->classAndSection();
        $type = ExamType::create(['name' => 'Term', 'is_active' => true]);
        $this->exam = Exam::create(['name' => 'Mid Term', 'exam_type_id' => $type->id, 'is_active' => true]);
        $this->subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
    }

    private User $admin;

    private function asTeacher(): User
    {
        $teacher = User::where('username', 'teacher-tester')->first() ?? $this->actingAsRole('teacher');
        $this->actingAs($teacher);

        return $teacher;
    }

    private function admit(string $name): int
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->placement)->id;
    }

    private function schedule(Subject $subject, float $full = 100, float $pass = 33): ExamSchedule
    {
        return ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'full_mark' => $full, 'pass_mark' => $pass,
        ]);
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    /** delete -> Trash tab -> restore -> force (only from the trash) -> bulk delete/restore/force. */
    private function lifecycle(string $prefix, string $var, callable $make, bool $checkDenied = true): void
    {
        $a = $make(1);
        $b = $make(2);

        $this->delete(route("$prefix.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$prefix.index"))->assertOk()
            ->assertViewHas($var, fn ($p) => ! in_array($a->id, $this->ids($p)) && in_array($b->id, $this->ids($p)));
        $this->get(route("$prefix.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => in_array($a->id, $this->ids($p)) && ! in_array($b->id, $this->ids($p)));

        $this->post(route("$prefix.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        // A live record cannot be force-deleted; a trashed one can.
        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('error');
        $this->assertNotNull($a::find($a->id));
        $this->delete(route("$prefix.destroy", $a));
        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('status');
        $this->assertNull($a::withTrashed()->find($a->id));

        // Bulk.
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]]);
        $this->post(route("$prefix.bulk"), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull($b::withTrashed()->find($b->id));
        $this->post(route("$prefix.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');

        if ($checkDenied) {
            $c = $make(3);
            $this->asTeacher();
            $this->delete(route("$prefix.destroy", $c))->assertForbidden();
            $this->post(route("$prefix.restore", $c->id))->assertForbidden();
            $this->delete(route("$prefix.force", $c->id))->assertForbidden();
            $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
            $this->actingAs($this->admin);
        }
    }

    // ---- soft delete / trash --------------------------------------------------

    public function test_exam_types_exams_and_grades_follow_the_trash_lifecycle(): void
    {
        $this->lifecycle('exam.types', 'types', fn ($n) => ExamType::create(['name' => "Kind $n", 'is_active' => true]));
        $this->lifecycle('exam.exams', 'exams', fn ($n) => Exam::create(['name' => "Test $n", 'is_active' => true]));
        $this->lifecycle('exam.grades', 'grades', fn ($n) => GradeScale::create(['name' => "G$n", 'gpa' => $n, 'mark_from' => $n * 10, 'mark_upto' => $n * 10 + 9]));
    }

    public function test_board_candidates_can_be_removed_and_brought_back(): void
    {
        $this->admit('Candidate One');
        $this->admit('Candidate Two');
        $this->post('/exam/board/register-class', ['exam_type' => 'SSC', 'exam_year' => (int) date('Y')] + ['class_id' => $this->placement['class_id']])
            ->assertSessionHasNoErrors();
        [$a, $b] = BoardRegistration::orderBy('id')->get()->all();

        // The candidate who removes one is the same user who may restore it; permanent delete is admin-only.
        $this->delete(route('exam.board.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route('exam.board.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('candidates', fn ($p) => $p->total() === 1 && $p->first()->is($a));
        $this->post(route('exam.board.restore', $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->post(route('exam.board.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);
        $this->post(route('exam.board.bulk'), ['action' => 'force', 'ids' => [$a->id]]);
        $this->assertNull(BoardRegistration::withTrashed()->find($a->id));

        // A teacher can remove / restore a candidate, but not delete one for good or act in bulk.
        $this->asTeacher();
        $this->post(route('exam.board.restore', $b->id))->assertRedirect();
        $this->assertNotSoftDeleted($b);
        $this->delete(route('exam.board.destroy', $b))->assertRedirect();
        $this->delete(route('exam.board.force', $b->id))->assertForbidden();
        $this->post(route('exam.board.bulk'), ['action' => 'force', 'ids' => [$b->id]])->assertForbidden();
    }

    public function test_lists_are_paginated_numbered_and_searchable(): void
    {
        foreach (range(1, 25) as $i) {
            ExamType::create(['name' => sprintf('Kind %02d', $i), 'is_active' => true]);
        }

        $this->get(route('exam.types.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Kind 11')->assertDontSee('Kind 01')->assertSee('Showing 11–20 of 26');

        $this->get(route('exam.types.index', ['q' => 'Kind 07']))->assertOk()->assertSee('Kind 07')->assertDontSee('Kind 08');
    }

    // ---- every page renders ---------------------------------------------------

    public function test_every_index_create_show_and_edit_page_renders(): void
    {
        $this->schedule($this->subject);
        $studentId = $this->admit('Smoke Student');
        $grade = GradeScale::create(['name' => 'A+', 'gpa' => 5, 'mark_from' => 80, 'mark_upto' => 100]);
        $type = ExamType::firstOrFail();
        $room = Classroom::create(['room_no' => 'R1', 'capacity' => 10, 'is_active' => true]);
        $q = ['exam_id' => $this->exam->id] + $this->placement;

        $this->post('/exam/marks', $q + ['subject_id' => $this->subject->id, 'marks' => [$studentId => 90]])->assertSessionHasNoErrors();
        app(ExamResultService::class)->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);
        $result = ExamResult::firstOrFail();
        $this->post('/exam/board/register-class', ['exam_type' => 'SSC', 'exam_year' => (int) date('Y'), 'class_id' => $this->placement['class_id']]);
        $registration = BoardRegistration::firstOrFail();
        $this->post('/exam/seat-plan', ['exam_id' => $this->exam->id, 'classroom_ids' => [$room->id], 'seats_per_bench' => 2])->assertSessionHasNoErrors();

        foreach ([
            route('exam.types.index'), route('exam.types.create'), route('exam.types.show', $type), route('exam.types.edit', $type),
            route('exam.exams.index'), route('exam.exams.create'), route('exam.exams.show', $this->exam), route('exam.exams.edit', $this->exam),
            route('exam.grades.index'), route('exam.grades.create'), route('exam.grades.show', $grade), route('exam.grades.edit', $grade),
            route('exam.exams.index', ['trashed' => 1]), route('exam.grades.index', ['trashed' => 1]),
            route('exam.schedules.index'), route('exam.schedules.index', $q),
            route('exam.marks.index'), route('exam.marks.index', $q + ['subject_id' => $this->subject->id]),
            route('exam.results.index'), route('exam.results.index', $q),
            route('exam.tabulationSheet.index'), route('exam.tabulationSheet.index', $q),
            route('exam.tabulationSheet.show', [$this->exam->id, $this->placement['class_id'], $this->placement['section_id']]),
            route('exam.progressReport.show', [$this->exam->id, $result->id]),
            route('exam.board.index'), route('exam.board.index', ['trashed' => 1]), route('exam.board.edit', $registration),
            route('exam.board.transcript', $studentId),
            route('exam.seat_plan.index'), route('exam.seat_plan.show', $this->exam),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // The schedule grid is read-only (no Save button) for someone who may not create schedules.
        $this->get(route('exam.schedules.index', $q))->assertSee(route('exam.schedules.store'), false);
    }

    // ---- E-1 / A-2: buttons the user cannot use are not shown -------------------

    public function test_a_teacher_is_not_offered_the_compute_button_and_cannot_use_it(): void
    {
        $q = ['exam_id' => $this->exam->id] + $this->placement;
        $compute = route('exam.results.compute');

        $this->get(route('exam.results.index', $q))->assertOk()->assertSee($compute, false);

        $this->asTeacher();
        $this->get(route('exam.results.index', $q))->assertOk()->assertDontSee($compute, false);
        $this->post($compute, $q)->assertForbidden();
    }

    // ---- E-3: marks entry limited to the teacher's subjects ---------------------

    public function test_a_subject_teacher_can_enter_marks_only_for_their_own_subject(): void
    {
        $bangla = $this->subject;
        $english = Subject::create(['name' => 'English', 'type' => 'theory', 'is_active' => true]);
        $this->schedule($bangla);
        $this->schedule($english);
        $id = $this->admit('Pupil');

        $teacher = $this->asTeacher();
        $staff = Staff::create(['user_id' => $teacher->id, 'full_name' => 'Rokeya', 'is_active' => true]);
        SubjectAssignment::create($this->placement + ['subject_id' => $bangla->id, 'teacher_id' => $staff->id, 'is_active' => true]);

        $q = ['exam_id' => $this->exam->id] + $this->placement;

        // Offered only their own paper.
        $this->get(route('exam.marks.index', $q))->assertOk()
            ->assertViewHas('subjects', fn ($s) => array_map('intval', $s->pluck('subject_id')->all()) === [$bangla->id]);

        $this->post('/exam/marks', $q + ['subject_id' => $english->id, 'marks' => [$id => 50]])->assertForbidden();
        $this->assertSame(0, Mark::count());

        $this->post('/exam/marks', $q + ['subject_id' => $bangla->id, 'marks' => [$id => 50]])->assertSessionHasNoErrors();
        $this->assertSame(1, Mark::count());

        // An admin is not restricted.
        $this->actingAs($this->admin);
        $this->post('/exam/marks', $q + ['subject_id' => $english->id, 'marks' => [$id => 60]])->assertSessionHasNoErrors();
        $this->assertSame(2, Mark::count());
    }

    // ---- E-4: only the class's own subjects on the schedule ---------------------

    public function test_the_schedule_offers_and_accepts_only_subjects_assigned_to_the_class(): void
    {
        $biology = Subject::create(['name' => 'Biology', 'type' => 'theory', 'is_active' => true]);
        $q = ['exam_id' => $this->exam->id] + $this->placement;

        // No subjects assigned to the class yet: everything is on offer (the school has not set it up).
        $this->get(route('exam.schedules.index', $q))->assertOk()->assertViewHas('subjects', fn ($s) => $s->count() === 2);

        SubjectAssignment::create($this->placement + ['subject_id' => $this->subject->id, 'is_active' => true]);

        $this->get(route('exam.schedules.index', $q))->assertOk()
            ->assertViewHas('subjects', fn ($s) => array_map('intval', $s->pluck('id')->all()) === [$this->subject->id]);

        $this->post('/exam/schedules', $q + ['include' => [$biology->id => 1], 'full_mark' => [$biology->id => 100], 'pass_mark' => [$biology->id => 33]])
            ->assertSessionHasErrors("include.{$biology->id}");
        $this->assertSame(0, ExamSchedule::count());

        $this->post('/exam/schedules', $q + ['include' => [$this->subject->id => 1], 'full_mark' => [$this->subject->id => 100], 'pass_mark' => [$this->subject->id => 33]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ExamSchedule::count());
    }

    public function test_a_cleared_mark_can_be_typed_again(): void
    {
        $this->schedule($this->subject);
        $id = $this->admit('Retyped');
        $body = ['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id] + $this->placement;

        $this->post('/exam/marks', $body + ['marks' => [$id => 40]])->assertSessionHasNoErrors();
        $this->post('/exam/marks', $body + ['marks' => [$id => '']])->assertSessionHasNoErrors();
        $this->assertSame(0, Mark::count());

        // The unique index still held the cleared (soft-deleted) row: typing the mark again was a 500.
        $this->post('/exam/marks', $body + ['marks' => [$id => 55]])->assertSessionHasNoErrors();
        $this->assertSame(1, Mark::count());
        $this->assertEquals(55, Mark::firstOrFail()->marks_obtained);
        $this->assertSame(1, Mark::withTrashed()->count());
    }

    // ---- E-7: equal totals share one position -----------------------------------

    public function test_students_on_the_same_total_share_a_position(): void
    {
        $this->schedule($this->subject, 100, 10);
        [$a, $b, $c, $d] = [$this->admit('A'), $this->admit('B'), $this->admit('C'), $this->admit('D')];

        $this->post('/exam/marks', ['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id] + $this->placement
            + ['marks' => [$a => 80, $b => 80, $c => 60, $d => 40]])->assertSessionHasNoErrors();

        app(ExamResultService::class)->computeResults($this->exam->id, $this->placement['class_id'], $this->placement['section_id']);

        $positions = ExamResult::pluck('position', 'student_id')->all();
        $this->assertSame(1, $positions[$a]);
        $this->assertSame(1, $positions[$b]);
        $this->assertSame(3, $positions[$c], 'the position after a tie skips ahead (1, 1, 3, 4)');
        $this->assertSame(4, $positions[$d]);
    }

    // ---- BD-1: a class can only sit the board exam it leads to -------------------

    public function test_a_class_cannot_be_registered_for_a_board_exam_it_does_not_lead_to(): void
    {
        $six = SchoolClass::create(['name' => 'Class 6', 'is_active' => true]);
        $ten = SchoolClass::create(['name' => 'Class 10', 'is_active' => true]);
        $year = (int) date('Y');

        $this->post('/exam/board/register-class', ['exam_type' => 'HSC', 'exam_year' => $year, 'class_id' => $six->id])
            ->assertSessionHasErrors('class_id');
        $this->post('/exam/board/register-class', ['exam_type' => 'SSC', 'exam_year' => $year, 'class_id' => $six->id])
            ->assertSessionHasErrors('class_id');
        $this->assertSame(0, BoardRegistration::count());

        $this->post('/exam/board/register-class', ['exam_type' => 'SSC', 'exam_year' => $year, 'class_id' => $ten->id])
            ->assertSessionHasNoErrors();

        $board = app(BoardService::class);
        foreach (['Class 10' => 10, 'X' => 10, 'Ten' => 10, 'Class IX' => 9, '১০' => 10, 'Class 12 Science' => 12, 'Nursery' => null, 'Test Class' => null] as $name => $level) {
            $this->assertSame($level, $board->classLevel($name), $name);
        }
        $this->assertTrue($board->sittingFitsClass('SSC', 'Test Class')['ok'], 'an unnumbered class name cannot be judged, so it is allowed');
    }

    // ---- VAL-1 and the grade restore guard --------------------------------------

    public function test_oversized_numbers_are_field_errors_and_a_grade_cannot_come_back_on_top_of_another(): void
    {
        $this->post('/exam/grades', ['name' => 'X', 'gpa' => 99999999999, 'mark_from' => 0, 'mark_upto' => 10])->assertSessionHasErrors('gpa');
        $this->post('/exam/grades', ['name' => 'X', 'gpa' => 1, 'mark_from' => 0, 'mark_upto' => 99999999999])->assertSessionHasErrors('mark_upto');

        $sid = $this->subject->id;
        $this->post('/exam/schedules', ['exam_id' => $this->exam->id] + $this->placement
            + ['include' => [$sid => 1], 'full_mark' => [$sid => 99999999999], 'pass_mark' => [$sid => 33]])
            ->assertSessionHasErrors("full_mark.$sid");

        $this->schedule($this->subject);
        $id = $this->admit('Big');
        $this->post('/exam/marks', ['exam_id' => $this->exam->id, 'subject_id' => $sid] + $this->placement + ['marks' => [$id => 99999999999]])
            ->assertSessionHasErrors("marks.$id");

        // Grade restore guard.
        $old = GradeScale::create(['name' => 'B', 'gpa' => 3, 'mark_from' => 60, 'mark_upto' => 69]);
        $old->delete();
        GradeScale::create(['name' => 'B2', 'gpa' => 3, 'mark_from' => 60, 'mark_upto' => 69]);

        $this->post(route('exam.grades.restore', $old->id))->assertSessionHas('error');
        $this->assertSoftDeleted($old);
    }

    // ---- seat plan ---------------------------------------------------------------

    public function test_the_seat_plan_exam_list_is_paginated(): void
    {
        foreach (range(1, 12) as $i) {
            Exam::create(['name' => sprintf('Paper %02d', $i), 'is_active' => true]);
        }

        $this->get(route('exam.seat_plan.index', ['per_page' => 10, 'page' => 2]))->assertOk()
            ->assertViewHas('examList', fn ($p) => $p->total() === 13 && $p->count() === 3);
    }
}
