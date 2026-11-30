<?php

namespace Modules\GuardianPortal\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\HomeworkStudent;
use Modules\Lesson\Models\Lesson;
use Modules\Lesson\Models\LessonTopic;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Services\TimetableService;
use Tests\TestCase;

/**
 * What the school sets for a class has to reach the family it is set for.
 *
 * Found in the browser: teachers could create homework, lesson plans and a
 * class routine, but neither a student nor a guardian had any page to read
 * them on, and a student's menu had no link to their online exams.
 */
class PortalSchoolworkTest extends TestCase
{
    use RefreshDatabase;

    private Student $mine;

    private Student $other;

    private User $guardian;

    private User $studentUser;

    private Subject $maths;

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $this->placement = $this->classAndSection();
        $otherClass = SchoolClass::create(['name' => 'Other Class', 'is_active' => true]);

        $admit = app(StudentAdmissionService::class);
        $this->mine = $admit->admit(['first_name' => 'Mine', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $this->placement);
        $this->other = $admit->admit(['first_name' => 'Other', 'guardian_name' => 'Aunt', 'guardian_mobile' => '01711000020', 'class_id' => $otherClass->id, 'section_id' => $this->placement['section_id']]);

        $this->guardian = $this->mine->fresh()->guardian->user;
        $this->studentUser = $this->mine->fresh()->user;
        $this->maths = Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true]);
    }

    private function homework(string $title, int $classId, bool $marked = false): Homework
    {
        $hw = Homework::create([
            'class_id' => $classId, 'section_id' => $this->placement['section_id'], 'subject_id' => $this->maths->id,
            'title' => $title, 'homework_date' => now()->toDateString(), 'submission_date' => now()->addDays(3)->toDateString(),
            'evaluation_marks' => 20,
        ]);

        if ($marked) {
            HomeworkStudent::create(['homework_id' => $hw->id, 'student_id' => $this->mine->id, 'is_complete' => true, 'obtained_marks' => 17, 'comment' => 'Neat work']);
        }

        return $hw;
    }

    public function test_a_guardian_sees_homework_set_for_their_childs_class_only(): void
    {
        $this->homework('Algebra sheet', $this->placement['class_id']);
        $this->homework('Someone elses sheet', $this->other->liveRecord()->first()->class_id);

        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}/homework")
            ->assertOk()
            ->assertSee('Algebra sheet')
            ->assertDontSee('Someone elses sheet');
    }

    public function test_marked_homework_shows_the_marks_and_comment(): void
    {
        $this->homework('Marked sheet', $this->placement['class_id'], marked: true);

        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}/homework")
            ->assertSee('17')
            ->assertSee('Neat work');
    }

    public function test_a_student_sees_their_own_homework(): void
    {
        $this->homework('Algebra sheet', $this->placement['class_id']);

        $this->actingAs($this->studentUser)
            ->get("/portal/children/{$this->mine->id}/homework")
            ->assertOk()
            ->assertSee('Algebra sheet');
    }

    public function test_lessons_show_with_their_topics(): void
    {
        $lesson = Lesson::create([
            'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id'],
            'subject_id' => $this->maths->id, 'title' => 'Linear equations', 'lesson_date' => now()->toDateString(),
        ]);
        LessonTopic::create(['lesson_id' => $lesson->id, 'title' => 'Solving for x', 'is_complete' => true, 'position' => 1]);
        LessonTopic::create(['lesson_id' => $lesson->id, 'title' => 'Word problems', 'is_complete' => false, 'position' => 2]);

        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}/lessons")
            ->assertOk()
            ->assertSee('Linear equations')
            ->assertSee('Solving for x')
            ->assertSee('50%');
    }

    public function test_the_class_routine_shows_the_weekly_grid(): void
    {
        $period = ClassPeriod::create(['name' => 'Period 1', 'start_time' => '09:00', 'end_time' => '09:40', 'position' => 1, 'is_active' => true]);
        app(TimetableService::class)->setEntry($this->placement['class_id'], $this->placement['section_id'], 'sunday', $period->id, ['subject_id' => $this->maths->id]);

        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}/routine")
            ->assertOk()
            ->assertSee('Period 1')
            ->assertSee('Maths');
    }

    public function test_another_familys_child_is_off_limits_on_every_new_page(): void
    {
        $this->actingAs($this->guardian);

        foreach (['homework', 'lessons', 'routine'] as $page) {
            $this->get("/portal/children/{$this->other->id}/{$page}")->assertForbidden();
        }
    }

    public function test_the_child_page_links_to_the_new_pages(): void
    {
        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}")
            ->assertSee("/portal/children/{$this->mine->id}/homework", false)
            ->assertSee("/portal/children/{$this->mine->id}/lessons", false)
            ->assertSee("/portal/children/{$this->mine->id}/routine", false);
    }

    public function test_a_student_has_a_tab_for_online_exams_and_a_guardian_does_not(): void
    {
        $this->actingAs($this->studentUser)->get('/portal')->assertSee('/online-exam/my-exams', false);

        $this->actingAs($this->guardian)->get('/portal')->assertDontSee('/online-exam/my-exams', false);
    }
}
