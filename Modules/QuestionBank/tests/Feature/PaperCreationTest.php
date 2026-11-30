<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * Building a paper, by hand or automatically.
 *
 * Found by using the screen: ids that did not exist were a 500, a question from
 * another class could be put in, marks that did not add up to the total were
 * saved without a word, an unticked-chapter auto build left an EMPTY paper
 * behind, and "no chapter picked" was a bare 422 error page.
 */
class PaperCreationTest extends QuestionBankTestCase
{
    // ------------------------------------------------------------- manual

    public function test_a_manual_paper_whose_questions_add_up_to_the_total_is_created_in_order(): void
    {
        $chapter = $this->chapter();
        $a = $this->question($chapter, 4);
        $b = $this->question($chapter, 6);

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$b->id, $a->id]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $paper = QbPaper::with('questions')->firstOrFail();
        $this->assertSame([$b->id, $a->id], $paper->questions->pluck('id')->all());
        $this->assertSame(10, $paper->total_marks);
    }

    public function test_a_manual_paper_whose_marks_do_not_add_up_is_rejected_with_both_numbers(): void
    {
        $chapter = $this->chapter();
        $a = $this->question($chapter, 4);
        $b = $this->question($chapter, 3);

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$a->id, $b->id]]))
            ->assertSessionHasErrors('question_ids');

        $message = session('errors')->first('question_ids');
        $this->assertStringContainsString('7 marks', $message);
        $this->assertStringContainsString('total is 10', $message);
        $this->assertStringContainsString('3 short', $message);
        $this->assertSame(0, QbPaper::count());
    }

    public function test_a_manual_paper_that_overshoots_the_total_is_rejected_too(): void
    {
        $chapter = $this->chapter();
        $a = $this->question($chapter, 8);
        $b = $this->question($chapter, 5);

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$a->id, $b->id]]))
            ->assertSessionHasErrors('question_ids');

        $this->assertStringContainsString('3 over', session('errors')->first('question_ids'));
        $this->assertSame(0, QbPaper::count());
    }

    public function test_a_manual_paper_with_no_questions_is_rejected(): void
    {
        $this->post('/question-bank/papers', $this->paperPost())->assertSessionHasErrors('question_ids');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => []]))->assertSessionHasErrors('question_ids');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_question_ids_that_do_not_exist_are_a_form_error_not_a_500(): void
    {
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [987654]]))->assertSessionHasErrors('question_ids');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => ['abc']]))->assertSessionHasErrors('question_ids.0');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => ['99999999999999999999']]))->assertSessionHasErrors('question_ids.0');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => 'oops']))->assertSessionHasErrors('question_ids');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_the_same_question_twice_is_rejected(): void
    {
        $a = $this->question($this->chapter(), 5);

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$a->id, $a->id]]))->assertSessionHasErrors();
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [(string) $a->id, '0'.$a->id]]))->assertSessionHasErrors();

        $this->assertSame(0, QbPaper::count());
    }

    public function test_a_question_from_another_class_or_subject_is_rejected(): void
    {
        $mine = $this->question($this->chapter(), 5);
        $otherClass = $this->question($this->chapter('Algebra', $this->otherClass()), 5);
        $otherSubject = $this->question($this->chapter('Acids', null, $this->otherSubject()), 5);

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$mine->id, $otherClass->id]]))
            ->assertSessionHasErrors('question_ids');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$mine->id, $otherSubject->id]]))
            ->assertSessionHasErrors('question_ids');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_an_unapproved_or_deleted_question_is_rejected(): void
    {
        $chapter = $this->chapter();
        $draft = $this->question($chapter, 5, ['source' => 'ai', 'is_approved' => false]);
        $gone = $this->question($chapter, 5);
        $gone->delete();

        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$draft->id]]))->assertSessionHasErrors('question_ids');
        $this->post('/question-bank/papers', $this->paperPost(['question_ids' => [$gone->id]]))->assertSessionHasErrors('question_ids');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_a_failed_post_goes_back_to_the_form_with_the_input_kept(): void
    {
        $this->from('/question-bank/papers/create')
            ->post('/question-bank/papers', $this->paperPost(['name' => 'Keep me']))
            ->assertRedirect('/question-bank/papers/create')
            ->assertSessionHasErrors('question_ids')
            ->assertSessionHasInput('name', 'Keep me');
    }

    // --------------------------------------------------------------- auto

    public function test_auto_generation_without_a_chapter_is_a_form_error_not_a_422_page(): void
    {
        $this->from('/question-bank/papers/create')
            ->post('/question-bank/papers', $this->paperPost(['mode' => 'auto']))
            ->assertRedirect('/question-bank/papers/create')
            ->assertSessionHasErrors('chapter_ids');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_auto_generation_with_chapters_that_do_not_exist_or_belong_elsewhere_is_rejected(): void
    {
        $mine = $this->chapter();
        $this->question($mine, 10);
        $elsewhere = $this->chapter('Algebra', $this->otherClass());
        $this->question($elsewhere, 10);

        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [987654]]))->assertSessionHasErrors('chapter_ids');
        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$elsewhere->id]]))->assertSessionHasErrors('chapter_ids');
        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$mine->id, $elsewhere->id]]))->assertSessionHasErrors('chapter_ids');
        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => ['x']]))->assertSessionHasErrors('chapter_ids.0');

        $this->assertSame(0, QbPaper::count());
    }

    public function test_auto_generation_rejects_an_unknown_difficulty(): void
    {
        $chapter = $this->chapter();
        $this->question($chapter, 10);

        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$chapter->id], 'auto_difficulty' => 'impossible']))
            ->assertSessionHasErrors('auto_difficulty');
    }

    public function test_auto_generation_fills_the_paper_to_exactly_the_total(): void
    {
        $chapter = $this->chapter();
        foreach ([2, 2, 2, 3, 3, 5] as $marks) {
            $this->question($chapter, $marks);
        }

        // Repeated: the fill is random, and the total must be hit every time.
        for ($i = 0; $i < 8; $i++) {
            $this->post('/question-bank/papers', $this->paperPost(['name' => "Auto {$i}", 'total_marks' => 7, 'mode' => 'auto', 'chapter_ids' => [$chapter->id]]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(8, QbPaper::count());
        foreach (QbPaper::with('questions')->get() as $paper) {
            $this->assertSame(7, (int) $paper->questions->sum('marks'));
        }
    }

    public function test_auto_generation_honours_the_difficulty_filter(): void
    {
        $chapter = $this->chapter();
        $easy = $this->question($chapter, 5, ['difficulty' => 'easy']);
        $this->question($chapter, 5, ['difficulty' => 'hard']);

        $this->post('/question-bank/papers', $this->paperPost(['total_marks' => 5, 'mode' => 'auto', 'chapter_ids' => [$chapter->id], 'auto_difficulty' => 'easy']))
            ->assertSessionHasNoErrors();

        $this->assertSame([$easy->id], QbPaper::with('questions')->firstOrFail()->questions->pluck('id')->all());
    }

    public function test_auto_generation_from_chapters_with_no_approved_questions_creates_nothing(): void
    {
        $chapter = $this->chapter();
        $this->question($chapter, 10, ['source' => 'ai', 'is_approved' => false]);

        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$chapter->id]]))
            ->assertSessionHasErrors('chapter_ids');

        $this->assertSame(0, QbPaper::count(), 'a failed build must not leave an empty paper behind');
    }

    public function test_auto_generation_that_cannot_reach_the_total_creates_nothing_and_says_why(): void
    {
        $chapter = $this->chapter();
        $this->question($chapter, 4);
        $this->question($chapter, 3);

        // Only 7 marks exist.
        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$chapter->id]]))
            ->assertSessionHasErrors('chapter_ids');
        $this->assertStringContainsString('7 marks', session('errors')->first('chapter_ids'));

        // Enough marks in total (4+4+4=12) but no combination makes 10.
        $this->question($chapter, 4);
        $this->question($chapter, 4);
        $this->post('/question-bank/papers', $this->paperPost(['total_marks' => 6, 'mode' => 'auto', 'chapter_ids' => [$chapter->id]]))
            ->assertSessionHasErrors('chapter_ids');
        $this->assertStringContainsString('exactly 6', session('errors')->first('chapter_ids'));

        $this->assertSame(0, QbPaper::count());
    }

    public function test_the_manual_questions_are_ignored_in_auto_mode(): void
    {
        $chapter = $this->chapter();
        $this->question($chapter, 10);

        $this->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$chapter->id], 'question_ids' => [987654]]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, QbPaper::count());
    }

    // ---------------------------------------------------------- other fields

    public function test_an_absurd_exam_date_is_rejected(): void
    {
        $question = $this->question($this->chapter(), 10);
        $base = $this->paperPost(['question_ids' => [$question->id]]);

        foreach (['99999-01-01', '1999-12-31', '2101-01-01', 'garbage', '2026-02-30', '01/02/2026'] as $bad) {
            $this->post('/question-bank/papers', ['exam_date' => $bad] + $base)->assertSessionHasErrors('exam_date');
        }
        $this->assertSame(0, QbPaper::count());

        $this->post('/question-bank/papers', ['exam_date' => '2026-12-31'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-31', QbPaper::firstOrFail()->exam_date->toDateString());
    }

    public function test_the_other_numeric_fields_are_bounded(): void
    {
        $question = $this->question($this->chapter(), 10);
        $base = $this->paperPost(['question_ids' => [$question->id]]);

        $this->post('/question-bank/papers', ['total_marks' => 1001] + $base)->assertSessionHasErrors('total_marks');
        $this->post('/question-bank/papers', ['total_marks' => 0] + $base)->assertSessionHasErrors('total_marks');
        $this->post('/question-bank/papers', ['duration_minutes' => 601] + $base)->assertSessionHasErrors('duration_minutes');
        $this->post('/question-bank/papers', ['class_id' => 999999] + $base)->assertSessionHasErrors('class_id');
        $this->post('/question-bank/papers', ['mode' => 'telepathy'] + $base)->assertSessionHasErrors('mode');
    }
}
