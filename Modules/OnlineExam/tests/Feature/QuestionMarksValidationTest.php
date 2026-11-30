<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\OnlineExam\Models\QuestionBank;
use Tests\TestCase;

/**
 * Online-exam question form.
 *
 * Found by typing into the real form: `marks` had no upper bound, and a value
 * such as 99999999999999 died with a 500 (the column is decimal(6,2)).
 */
class QuestionMarksValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @param array<string,mixed> $over */
    private function payload(array $over = []): array
    {
        return $over + [
            'type' => 'fill', 'difficulty' => 'easy',
            'question' => 'The capital of Bangladesh is ____.', 'answer_text' => 'Dhaka',
            'marks' => 2,
        ];
    }

    public function test_a_valid_question_saves(): void
    {
        $this->post('/online-exam/questions', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, QuestionBank::count());
    }

    public function test_marks_too_large_for_the_column_are_a_field_error_not_a_500(): void
    {
        $this->post('/online-exam/questions', $this->payload(['marks' => 99999999999999]))
            ->assertSessionHasErrors('marks');

        $this->assertSame(0, QuestionBank::count());
    }

    public function test_a_question_worth_more_than_100_is_rejected(): void
    {
        $this->post('/online-exam/questions', $this->payload(['marks' => 101]))->assertSessionHasErrors('marks');
    }

    public function test_a_question_worth_exactly_100_is_accepted(): void
    {
        $this->post('/online-exam/questions', $this->payload(['marks' => 100]))->assertSessionHasNoErrors();
    }

    public function test_negative_marks_are_rejected(): void
    {
        $this->post('/online-exam/questions', $this->payload(['marks' => -1]))->assertSessionHasErrors('marks');
    }

    public function test_editing_a_question_to_a_huge_mark_is_rejected(): void
    {
        $this->post('/online-exam/questions', $this->payload());
        $question = QuestionBank::firstOrFail();

        $this->put("/online-exam/questions/{$question->id}", $this->payload(['marks' => 99999999999999]))
            ->assertSessionHasErrors('marks');

        $this->assertEquals(2, $question->fresh()->marks);
    }
}
