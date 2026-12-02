<?php

namespace Modules\OnlineExam\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\QuestionBank;
use Modules\OnlineExam\Models\QuestionGroup;
use Tests\TestCase;

/**
 * Shared set-up for the Online Exam tests: roles, an active year, a signed-in super-admin,
 * and quick builders for groups, questions, exams and an enrolled student.
 */
abstract class OnlineExamTestCase extends TestCase
{
    use RefreshDatabase;

    /** @var array{class_id:int, section_id:int} */
    protected array $cs;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
        $this->cs = $this->classAndSection();
    }

    protected function group(string $title = 'Algebra'): QuestionGroup
    {
        return QuestionGroup::create(['title' => $title, 'is_active' => true]);
    }

    /** A true/false question (needs no options). */
    protected function question(string $text = 'The sky is blue', array $over = []): QuestionBank
    {
        return QuestionBank::create($over + [
            'type' => 'truefalse', 'difficulty' => 'easy', 'question' => $text,
            'marks' => 2, 'correct_bool' => true, 'is_active' => true,
        ]);
    }

    /** An MCQ with the given option titles; indexes in $correct (0-based) are the right ones. */
    protected function mcq(array $titles = ['A', 'B', 'C'], array $correct = [0], string $text = 'Pick'): QuestionBank
    {
        $q = $this->question($text, ['type' => 'mcq', 'correct_bool' => null, 'marks' => 3]);

        foreach ($titles as $i => $title) {
            $q->options()->create(['title' => $title, 'is_correct' => in_array($i, $correct, true)]);
        }

        return $q->load('options');
    }

    protected function exam(string $title = 'Quiz One', array $over = []): OnlineExam
    {
        return OnlineExam::create($over + $this->cs + ['title' => $title, 'auto_mark' => true, 'is_published' => false]);
    }

    /** An exam with one question attached, published, open all day today. */
    protected function liveExam(array $over = [], ?QuestionBank $question = null): OnlineExam
    {
        $exam = $this->exam('Live Quiz', $over + ['is_published' => true, 'exam_date' => now()->toDateString()]);
        $exam->questions()->attach(($question ?? $this->question())->id, ['position' => 1]);

        return $exam;
    }

    /** An enrolled student with a login; acts as them. */
    protected function actingAsStudent(string $name = 'Rahim Uddin'): Student
    {
        $student = app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->cs);
        $this->actingAs($student->user);

        return $student;
    }
}
