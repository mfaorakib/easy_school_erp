<?php

namespace Modules\QuestionBank\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Services\LicenseService;
use Tests\TestCase;

/**
 * Shared set-up for the Question Bank tests: roles, an active year, a signed-in
 * super-admin, the 'question_bank' licence switched on (the module's routes are
 * behind license:question_bank - without a row in qb_licenses every URL is a
 * 403), and one class + subject to hang chapters and questions on.
 */
abstract class QuestionBankTestCase extends TestCase
{
    use RefreshDatabase;

    protected SchoolClass $class;

    protected Subject $subject;

    private ?QbChapter $defaultChapter = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCore();
        $this->actingAsRole('super-admin');
        app(LicenseService::class)->activate('question_bank');

        $this->class = SchoolClass::create(['name' => 'Class Ten', 'is_active' => true]);
        $this->subject = Subject::create(['name' => 'Physics', 'type' => 'theory', 'is_active' => true]);
    }

    protected function otherClass(): SchoolClass
    {
        return SchoolClass::create(['name' => 'Class Nine', 'is_active' => true]);
    }

    protected function otherSubject(): Subject
    {
        return Subject::create(['name' => 'Chemistry', 'type' => 'theory', 'is_active' => true]);
    }

    /** One shared chapter per test, for tests that just need somewhere to put things. */
    protected function defaultChapter(): QbChapter
    {
        return $this->defaultChapter ??= $this->chapter('Default Chapter');
    }

    protected function chapter(string $name = 'Motion', ?SchoolClass $class = null, ?Subject $subject = null): QbChapter
    {
        return QbChapter::create([
            'class_id' => ($class ?? $this->class)->id,
            'subject_id' => ($subject ?? $this->subject)->id,
            'name' => $name,
        ]);
    }

    /** An approved theory question worth $marks, in $chapter (its class/subject are taken from the chapter, as the controller does). */
    protected function question(QbChapter $chapter, int $marks = 1, array $overrides = []): QbQuestion
    {
        return QbQuestion::create($overrides + [
            'qb_chapter_id' => $chapter->id,
            'class_id' => $chapter->class_id,
            'subject_id' => $chapter->subject_id,
            'type' => 'theory',
            'question_text' => "Question worth {$marks}",
            'answer_text' => 'An answer',
            'marks' => $marks,
            'difficulty' => 'medium',
            'source' => 'manual',
            'is_approved' => true,
        ]);
    }

    /** A valid MCQ form post; override any field. */
    protected function mcq(QbChapter $chapter, array $overrides = []): array
    {
        return $overrides + [
            'qb_chapter_id' => $chapter->id,
            'type' => 'mcq',
            'question_text' => 'Which is a vector?',
            'options' => ['Speed', 'Velocity', 'Mass', 'Time'],
            'correct_option_index' => 1,
            'marks' => 1,
            'difficulty' => 'easy',
        ];
    }

    /** A valid paper form post; override any field. */
    protected function paperPost(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Half Yearly',
            'class_id' => $this->class->id,
            'subject_id' => $this->subject->id,
            'total_marks' => 10,
            'mode' => 'manual',
        ];
    }
}
