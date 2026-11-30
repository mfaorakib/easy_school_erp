<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * qb_chapters is unique on (class, subject, name) and the table soft-deletes,
 * so the index also counts rows nobody can see. A duplicate name used to be a
 * raw SQL error, on create and on rename.
 */
class ChapterRulesTest extends QuestionBankTestCase
{
    private function body(string $name, array $overrides = []): array
    {
        return $overrides + ['class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'name' => $name];
    }

    public function test_a_duplicate_chapter_name_is_a_form_error_on_create(): void
    {
        $this->chapter('Motion');

        $this->post('/question-bank/chapters', $this->body('Motion'))->assertSessionHasErrors('name');

        $this->assertSame(1, QbChapter::count());
    }

    public function test_the_duplicate_check_ignores_case_and_surrounding_spaces_like_the_index_does(): void
    {
        $this->chapter('Motion');

        $this->post('/question-bank/chapters', $this->body('  MOTION '))->assertSessionHasErrors('name');
    }

    public function test_the_same_name_is_fine_in_another_class_or_subject(): void
    {
        $this->chapter('Motion');

        $this->post('/question-bank/chapters', $this->body('Motion', ['class_id' => $this->otherClass()->id]))->assertSessionHasNoErrors();
        $this->post('/question-bank/chapters', $this->body('Motion', ['subject_id' => $this->otherSubject()->id]))->assertSessionHasNoErrors();

        $this->assertSame(3, QbChapter::count());
    }

    public function test_renaming_onto_an_existing_chapter_is_a_form_error(): void
    {
        $this->chapter('Motion');
        $heat = $this->chapter('Heat');

        $this->put("/question-bank/chapters/{$heat->id}", $this->body('Motion'))->assertSessionHasErrors('name');

        $this->assertSame('Heat', $heat->fresh()->name);
    }

    public function test_saving_a_chapter_with_its_own_name_unchanged_is_not_a_duplicate(): void
    {
        $motion = $this->chapter('Motion');

        $this->put("/question-bank/chapters/{$motion->id}", $this->body('Motion'))->assertSessionHasNoErrors();
    }

    public function test_a_name_held_by_a_deleted_chapter_can_be_used_again_on_create(): void
    {
        $old = $this->chapter('Motion');
        $old->delete();

        $this->post('/question-bank/chapters', $this->body('Motion'))->assertSessionHasNoErrors();

        $this->assertSame(1, QbChapter::count());
        $this->assertSame('Motion', QbChapter::firstOrFail()->name);
        // The deleted one is kept (it may still be referenced by printed papers), just renamed out of the way.
        $this->assertSame(2, QbChapter::withTrashed()->count());
        $this->assertSame("Motion [deleted #{$old->id}]", QbChapter::onlyTrashed()->firstOrFail()->name);
    }

    public function test_a_name_held_by_a_deleted_chapter_can_be_used_again_on_rename(): void
    {
        $this->chapter('Motion')->delete();
        $heat = $this->chapter('Heat');

        $this->put("/question-bank/chapters/{$heat->id}", $this->body('Motion'))->assertSessionHasNoErrors();

        $this->assertSame('Motion', $heat->fresh()->name);
        $this->assertSame(2, QbChapter::withTrashed()->count());
    }

    public function test_a_chapter_name_longer_than_the_limit_is_rejected(): void
    {
        $this->post('/question-bank/chapters', $this->body(str_repeat('অ', 151)))->assertSessionHasErrors('name');
        $this->post('/question-bank/chapters', $this->body(str_repeat('অ', 150)))->assertSessionHasNoErrors();
    }

    public function test_a_chapter_must_name_a_real_class_and_subject(): void
    {
        $this->post('/question-bank/chapters', $this->body('X', ['class_id' => 999999]))->assertSessionHasErrors('class_id');
        $this->post('/question-bank/chapters', $this->body('X', ['subject_id' => '99999999999999999999']))->assertSessionHasErrors('subject_id');

        $this->subject->delete();
        $this->post('/question-bank/chapters', $this->body('X'))->assertSessionHasErrors('subject_id');
    }

    public function test_moving_a_chapter_moves_its_questions_with_it(): void
    {
        $chapter = $this->chapter('Motion');
        $question = $this->question($chapter);
        $nine = $this->otherClass();

        $this->put("/question-bank/chapters/{$chapter->id}", $this->body('Motion', ['class_id' => $nine->id]))->assertSessionHasNoErrors();

        $this->assertSame($nine->id, $question->fresh()->class_id);
    }

    public function test_deleting_a_chapter_with_questions_redirects_back_with_a_message_not_a_422_page(): void
    {
        $chapter = $this->chapter('Motion');
        $this->question($chapter);

        $this->delete("/question-bank/chapters/{$chapter->id}")
            ->assertRedirect(route('qb.chapters.index'))
            ->assertSessionHas('error');

        $this->assertNotNull($chapter->fresh());
    }

    public function test_deleting_an_empty_chapter_still_works(): void
    {
        $chapter = $this->chapter('Motion');

        $this->delete("/question-bank/chapters/{$chapter->id}")->assertRedirect(route('qb.chapters.index'))->assertSessionHas('status');

        $this->assertSoftDeleted($chapter);
    }
}
