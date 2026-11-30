<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * question_text / answer_text / instructions are TEXT columns: 65,535 BYTES,
 * and a Bangla letter is 3 bytes. With no limit a long paste was "Data too long"
 * and a 500; with a limit in characters the right number is the one that still
 * fits when every character is the widest it can be.
 */
class QuestionTextLimitsTest extends QuestionBankTestCase
{
    private function theory(array $overrides = []): array
    {
        return $overrides + [
            'qb_chapter_id' => $this->defaultChapter()->id,
            'type' => 'theory',
            'question_text' => 'Explain inertia.',
            'answer_text' => 'A body resists a change in its motion.',
            'marks' => 5,
            'difficulty' => 'medium',
        ];
    }

    public function test_a_question_and_answer_of_the_maximum_length_in_bangla_are_stored(): void
    {
        $bangla = str_repeat('অ', 10000); // 30,000 bytes

        $this->post('/question-bank/questions', $this->theory(['question_text' => $bangla, 'answer_text' => $bangla]))
            ->assertSessionHasNoErrors();

        $question = QbQuestion::firstOrFail();
        $this->assertSame(10000, mb_strlen($question->question_text));
        $this->assertSame(10000, mb_strlen($question->answer_text));
    }

    public function test_the_maximum_length_in_four_byte_characters_still_fits_the_column(): void
    {
        $emoji = str_repeat("\u{1F600}", 10000); // 40,000 bytes - the worst case

        $this->post('/question-bank/questions', $this->theory(['question_text' => $emoji, 'answer_text' => $emoji]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, QbQuestion::count());
    }

    public function test_an_oversized_question_is_a_validation_error_not_a_500(): void
    {
        $this->post('/question-bank/questions', $this->theory(['question_text' => str_repeat('অ', 10001)]))
            ->assertSessionHasErrors('question_text');

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_an_oversized_theory_answer_is_a_validation_error(): void
    {
        $this->post('/question-bank/questions', $this->theory(['answer_text' => str_repeat('a', 10001)]))
            ->assertSessionHasErrors('answer_text');

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_an_oversized_question_cannot_be_saved_through_an_edit_either(): void
    {
        $question = $this->question($this->defaultChapter());

        $this->put("/question-bank/questions/{$question->id}", $this->theory([
            'qb_chapter_id' => $question->qb_chapter_id,
            'question_text' => str_repeat('x', 70000),
        ]))->assertSessionHasErrors('question_text');

        $this->assertSame('Question worth 1', $question->fresh()->question_text);
    }

    public function test_an_mcq_option_is_capped_at_the_column_width(): void
    {
        $chapter = $this->chapter();

        $this->post('/question-bank/questions', $this->mcq($chapter, ['options' => [str_repeat('অ', 255), 'B']]))
            ->assertSessionHasNoErrors();
        $this->assertSame(255, mb_strlen(QbQuestionOption::orderBy('position')->first()->option_text));

        $this->post('/question-bank/questions', $this->mcq($chapter, ['options' => [str_repeat('অ', 256), 'B']]))
            ->assertSessionHasErrors('options.0');
    }

    public function test_an_mcq_cannot_carry_hundreds_of_options(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->chapter(), [
            'options' => array_map(fn ($i) => "Option {$i}", range(1, 300)),
        ]))->assertSessionHasErrors('options');

        $this->assertSame(0, QbQuestionOption::count());
    }

    public function test_paper_instructions_of_the_maximum_length_in_bangla_are_stored(): void
    {
        $question = $this->question($this->chapter(), 10);
        $bangla = str_repeat('অ', 5000); // 15,000 bytes

        $this->post('/question-bank/papers', $this->paperPost([
            'instructions' => $bangla,
            'question_ids' => [$question->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(5000, mb_strlen(QbPaper::firstOrFail()->instructions));
    }

    public function test_oversized_paper_instructions_are_a_validation_error(): void
    {
        $question = $this->question($this->chapter(), 10);

        $this->post('/question-bank/papers', $this->paperPost([
            'instructions' => str_repeat('অ', 5001),
            'question_ids' => [$question->id],
        ]))->assertSessionHasErrors('instructions');

        $this->assertSame(0, QbPaper::count());
    }
}
