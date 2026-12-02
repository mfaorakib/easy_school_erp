<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * The create-paper screen. Auto mode used to post no chapters at all: the
 * chapter boxes were `disabled` and the script only re-enabled elements whose
 * own class was `qb-auto-field` - but that class sat on the wrapping <label>,
 * not on the <input>.
 *
 * The screen is now built from the shared form components; what matters is unchanged:
 * each mode's panel is switched wholesale (every input/select/textarea inside it), so
 * auto mode posts its chapters and manual mode posts its questions.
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

    public function test_the_chapter_checkboxes_and_difficulty_select_live_inside_the_auto_panel(): void
    {
        $html = $this->page();

        $auto = substr($html, strpos($html, 'id="qb-mode-auto"'));
        $auto = substr($auto, 0, strpos($auto, '</form>'));

        $this->assertMatchesRegularExpression('/<input type="checkbox" name="chapter_ids\[\]" value="\d+"/', $auto);
        $this->assertMatchesRegularExpression('/<select[^>]*name="auto_difficulty"/', $auto);

        $manual = substr($html, strpos($html, 'id="qb-mode-manual"'), strpos($html, 'id="qb-mode-auto"') - strpos($html, 'id="qb-mode-manual"'));
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="question_ids\[\]" value="\d+"/', $manual);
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
