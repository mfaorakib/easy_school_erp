<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * The create-paper screen. Auto mode used to post no chapters at all: the
 * chapter boxes were `disabled` and the script only re-enabled elements whose
 * own class was `qb-auto-field` - but that class sat on the wrapping <label>,
 * not on the <input>.
 */
class PaperFormMarkupTest extends QuestionBankTestCase
{
    private function page(): string
    {
        $chapter = $this->chapter('Motion');
        $this->question($chapter, 5);

        return $this->get('/question-bank/papers/create?class_id='.$this->class->id.'&subject_id='.$this->subject->id)
            ->assertOk()
            ->getContent();
    }

    public function test_the_chapter_checkboxes_and_difficulty_select_carry_the_class_the_script_toggles(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('/<input type="checkbox" class="qb-auto-field" name="chapter_ids\[\]"/', $html);
        $this->assertMatchesRegularExpression('/<select name="auto_difficulty" class="qb-auto-field"/', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" class="qb-manual-field" name="question_ids\[\]"/', $html);
    }

    public function test_the_script_switches_every_field_inside_each_panel_not_just_labels(): void
    {
        $html = $this->page();

        // Each mode panel is switched wholesale: every input/select/textarea inside it.
        $this->assertStringContainsString("querySelectorAll('input, select, textarea')", $html);
        $this->assertStringContainsString('field.disabled = !active', $html);
        $this->assertStringContainsString('id="qb-mode-auto"', $html);
        $this->assertStringContainsString('id="qb-mode-manual"', $html);
        // ...and it runs once on load, so the page starts in the state its radio says.
        $this->assertStringContainsString("addEventListener('DOMContentLoaded', qbToggleMode)", $html);
    }

    public function test_the_chapter_boxes_are_no_longer_hard_coded_as_disabled(): void
    {
        $html = $this->page();

        $this->assertDoesNotMatchRegularExpression('/name="chapter_ids\[\]"[^>]*\bdisabled\b/', $html);
    }

    public function test_after_a_failed_post_the_form_comes_back_in_the_mode_and_with_the_ticks_it_had(): void
    {
        $chapter = $this->chapter('Motion');
        $this->question($chapter, 5);

        $this->from('/question-bank/papers/create?class_id='.$this->class->id.'&subject_id='.$this->subject->id)
            ->post('/question-bank/papers', $this->paperPost(['mode' => 'auto', 'chapter_ids' => [$chapter->id], 'total_marks' => 99]));

        $html = $this->get('/question-bank/papers/create?class_id='.$this->class->id.'&subject_id='.$this->subject->id)->getContent();

        $this->assertMatchesRegularExpression('/name="mode" value="auto" checked/', $html);
        $this->assertMatchesRegularExpression('/name="chapter_ids\[\]" value="'.$chapter->id.'" checked/', $html);
        $this->assertStringContainsString('value="99"', $html);
    }
}
