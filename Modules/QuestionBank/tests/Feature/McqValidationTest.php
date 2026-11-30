<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * An MCQ must always end up with exactly one correct option and an answer that
 * matches it. The correct-answer radio posts the POSITION OF THE INPUT ON THE
 * FORM (blank slots included), so an out-of-range value, or one pointing at an
 * empty slot, used to save a question with no correct option and an empty
 * answer_text.
 */
class McqValidationTest extends QuestionBankTestCase
{
    public function test_a_valid_mcq_stores_the_marked_option_as_its_answer(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter()))->assertSessionHasNoErrors();

        $question = QbQuestion::with('options')->firstOrFail();
        $this->assertSame('Velocity', $question->answer_text);
        $this->assertSame(['Velocity'], $question->options->where('is_correct', true)->pluck('option_text')->all());
        $this->assertCount(4, $question->options);
    }

    public function test_a_correct_index_past_the_last_option_is_rejected(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), ['correct_option_index' => 7]))
            ->assertSessionHasErrors('correct_option_index');

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_a_correct_index_pointing_at_a_blank_option_is_rejected(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), [
            'options' => ['Speed', 'Velocity', '', ''],
            'correct_option_index' => 3,
        ]))->assertSessionHasErrors('correct_option_index');

        $this->assertSame(0, QbQuestion::count());
        $this->assertSame(0, QbQuestionOption::count());
    }

    public function test_a_negative_or_non_numeric_correct_index_is_rejected(): void
    {
        foreach ([-1, 'abc', ''] as $bad) {
            $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), ['correct_option_index' => $bad]))
                ->assertSessionHasErrors('correct_option_index');
        }

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_identical_options_are_rejected_ignoring_case_and_padding(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), [
            'options' => ['Velocity', 'velocity ', 'Mass', 'Time'],
        ]))->assertSessionHasErrors('options');

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_an_mcq_needs_two_real_options(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), [
            'options' => ['Only one', '', '', ''],
            'correct_option_index' => 0,
        ]))->assertSessionHasErrors('options');

        $this->assertSame(0, QbQuestion::count());
    }

    public function test_a_blank_slot_between_options_is_allowed_and_the_right_option_stays_correct(): void
    {
        // The form always shows four inputs. Option 2 left empty, option 3 ("Mass") ticked.
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), [
            'options' => ['Speed', '', 'Mass', 'Time'],
            'correct_option_index' => 2,
        ]))->assertSessionHasNoErrors();

        $question = QbQuestion::with('options')->firstOrFail();
        $this->assertSame('Mass', $question->answer_text);
        $this->assertSame(['Speed', 'Mass', 'Time'], $question->options->pluck('option_text')->all());
        // Positions are compacted, so the edit form (which lists stored options in
        // order) ticks the same option the teacher ticked.
        $this->assertSame([0, 1, 2], $question->options->pluck('position')->all());
        $this->assertSame(1, $question->options->firstWhere('is_correct', true)->position);
    }

    public function test_editing_re_validates_the_correct_option(): void
    {
        $this->post('/question-bank/questions', $this->mcq($chapter = $this->defaultChapter()));
        $question = QbQuestion::firstOrFail();

        $this->put("/question-bank/questions/{$question->id}", $this->mcq($chapter, ['correct_option_index' => 9]))
            ->assertSessionHasErrors('correct_option_index');

        $this->assertSame('Velocity', $question->fresh()->answer_text);

        $this->put("/question-bank/questions/{$question->id}", $this->mcq($chapter, ['correct_option_index' => 0]))
            ->assertSessionHasNoErrors();

        $question->refresh()->load('options');
        $this->assertSame('Speed', $question->answer_text);
        $this->assertCount(4, $question->options);
        $this->assertSame(1, $question->options->where('is_correct', true)->count());
    }

    public function test_the_edit_form_ticks_the_stored_correct_option(): void
    {
        $this->post('/question-bank/questions', $this->mcq($this->defaultChapter(), [
            'options' => ['Speed', '', 'Mass', 'Time'],
            'correct_option_index' => 2,
        ]));
        $question = QbQuestion::firstOrFail();

        $html = $this->get("/question-bank/questions/{$question->id}/edit")->assertOk()->getContent();

        // 'Mass' is the second stored option, so the second radio (value 1) is checked.
        $this->assertMatchesRegularExpression('/<input type="radio" name="correct_option_index" value="1"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input type="radio" name="correct_option_index" value="[023]"\s+checked/', $html);
    }

    public function test_a_true_false_question_needs_a_real_answer(): void
    {
        $chapter = $this->defaultChapter();
        $base = ['qb_chapter_id' => $chapter->id, 'type' => 'true_false', 'question_text' => 'The Earth is round.', 'marks' => 1, 'difficulty' => 'easy'];

        $this->post('/question-bank/questions', $base + ['answer_text' => 'maybe'])->assertSessionHasErrors('answer_text');
        $this->post('/question-bank/questions', $base + ['answer_text' => 'true'])->assertSessionHasNoErrors();

        $this->assertSame(1, QbQuestion::count());
    }

    public function test_a_question_cannot_be_filed_under_a_deleted_chapter(): void
    {
        $chapter = $this->defaultChapter();
        $chapter->delete();

        $this->post('/question-bank/questions', $this->mcq($chapter))->assertSessionHasErrors('qb_chapter_id');
    }
}
