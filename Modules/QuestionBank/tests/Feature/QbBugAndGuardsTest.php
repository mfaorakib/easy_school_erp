<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Services\AiQuestionGeneratorService;
use Modules\QuestionBank\Support\AiErrors;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/**
 * QA AI-1 (raw parser errors, a generation that never starts) and QB-1 (a "PDF" that was HTML,
 * a paper that could not be edited) plus the guards that keep a delete from damaging saved papers.
 */
class QbBugAndGuardsTest extends QuestionBankTestCase
{
    private function upload(array $over = []): QbPdfUpload
    {
        $chapter = $this->defaultChapter();

        return QbPdfUpload::create($over + [
            'class_id' => $chapter->class_id, 'subject_id' => $chapter->subject_id, 'qb_chapter_id' => $chapter->id,
            'file_path' => 'question-bank-pdfs/x.pdf', 'original_filename' => 'chapter-1.pdf',
            'question_type' => 'mixed', 'requested_count' => 5, 'difficulty' => 'mixed', 'status' => 'pending',
        ]);
    }

    // ------------------------------------------------------------------ AI-1

    public function test_a_raw_parser_or_api_message_becomes_a_plain_sentence(): void
    {
        $unreadable = __('a6.ai_pdf_unreadable');

        $this->assertSame($unreadable, AiErrors::friendly('Unable to find startxref 0'));
        $this->assertSame($unreadable, AiErrors::friendly('Secured pdf file are currently not supported.'));
        $this->assertSame(__('a6.ai_pdf_no_text'), AiErrors::friendly('No extractable text found in this PDF — it may be a scanned image'));
        $this->assertSame(__('a6.ai_no_key'), AiErrors::friendly('No Gemini API key configured — add one under Question Bank Settings.'));
        $this->assertSame(__('a6.ai_quota'), AiErrors::friendly('Gemini API request failed (429): quota exceeded'));
        $this->assertSame(__('a6.ai_key_rejected'), AiErrors::friendly('Gemini API request failed (400): API key not valid.'));
        $this->assertSame(__('a6.ai_unavailable'), AiErrors::friendly('Gemini API request failed (503): overloaded'));
        $this->assertSame(__('a6.ai_bad_response'), AiErrors::friendly('Could not parse a JSON array out of the AI response: <html>'));
        $this->assertSame(__('a6.ai_generic'), AiErrors::friendly('SQLSTATE[HY000]: something odd'));
        $this->assertSame('', AiErrors::friendly(null));

        // The API key never survives into what is stored.
        $this->assertStringNotContainsString('SECRET123', AiErrors::scrub('cURL error 6 for https://x.test/m:generate?key=SECRET123&alt=json'));
    }

    public function test_a_failed_upload_shows_the_friendly_reason_never_the_parser_text(): void
    {
        $upload = $this->upload(['status' => 'failed', 'error_message' => 'Unable to find startxref 0']);

        $this->get(route('qb.uploads.index'))->assertOk()
            ->assertSee(__('a6.ai_pdf_unreadable'))->assertDontSee('startxref');
        $this->get(route('qb.uploads.show', $upload))->assertOk()
            ->assertSee(__('a6.ai_pdf_unreadable'))->assertDontSee('startxref');
    }

    public function test_a_corrupt_pdf_fails_the_upload_with_a_scrubbed_message_and_a_friendly_screen(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('question-bank-pdfs/bad.pdf', 'this is not a pdf at all');
        $upload = $this->upload(['file_path' => 'question-bank-pdfs/bad.pdf', 'status' => 'processing']);

        try {
            app(AiQuestionGeneratorService::class)->generateFromUpload($upload);
            $this->fail('A corrupt PDF must fail.');
        } catch (\Throwable) {
        }

        $upload->refresh();
        $this->assertSame('failed', $upload->status);
        $this->assertNotSame('', $upload->friendlyError());
        $this->assertStringNotContainsString($upload->error_message ?: 'zzz-none', $upload->friendlyError());
        $this->get(route('qb.uploads.show', $upload))->assertOk()->assertSee($upload->friendlyError());
    }

    public function test_a_generation_that_never_started_says_the_worker_is_not_running(): void
    {
        config(['queue.default' => 'database']);
        $old = $this->upload();
        $old->created_at = now()->subMinutes(10);
        $old->saveQuietly();

        $this->get(route('qb.uploads.index'))->assertOk()
            ->assertSee(__('a6.worker_title'))->assertSee('queue:work');
        $this->get(route('qb.uploads.show', $old))->assertOk()->assertSee(__('a6.worker_title'));
    }

    public function test_a_fresh_upload_or_a_sync_queue_shows_no_worker_warning(): void
    {
        config(['queue.default' => 'database']);
        $this->upload();
        $this->get(route('qb.uploads.index'))->assertOk()->assertDontSee(__('a6.worker_title'));

        config(['queue.default' => 'sync']);
        QbPdfUpload::query()->update(['created_at' => now()->subHour()]);
        $this->get(route('qb.uploads.index'))->assertOk()->assertDontSee(__('a6.worker_title'));
    }

    // ------------------------------------------------------------------ QB-1

    private function paperWithQuestions(): QbPaper
    {
        $chapter = $this->defaultChapter();
        $a = $this->question($chapter, 4, ['question_text' => 'Define velocity']);
        $b = $this->question($chapter, 6, ['question_text' => 'State Newton law']);
        $paper = QbPaper::create($this->paperPost(['name' => 'Unit test', 'total_marks' => 10]) + ['exam_date' => null]);
        $paper->questions()->attach([$a->id => ['position' => 0], $b->id => ['position' => 1]]);

        return $paper;
    }

    public function test_view_pdf_is_a_real_pdf_and_the_print_page_is_html(): void
    {
        $paper = $this->paperWithQuestions();

        $pdf = $this->get(route('qb.papers.pdf', $paper));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get(route('qb.papers.print', $paper))->assertOk()->assertSee('Define velocity')->assertSee('window.print()', false);
    }

    public function test_a_paper_can_be_edited_details_and_questions(): void
    {
        $paper = $this->paperWithQuestions();
        $chapter = $this->defaultChapter();
        $c = $this->question($chapter, 10, ['question_text' => 'Explain gravity']);

        $this->get(route('qb.papers.show', $paper))->assertOk()->assertSee(route('qb.papers.edit', $paper), false);
        $this->get(route('qb.papers.edit', $paper))->assertOk()->assertSee('Unit test')->assertSee('Define velocity');

        // Swap the two questions for one worth the whole 10 marks, and rename.
        $this->put(route('qb.papers.update', $paper), [
            'name' => 'Unit test (revised)', 'total_marks' => 10, 'duration_minutes' => 45, 'instructions' => 'Be brief.',
            'question_ids' => [$c->id],
        ])->assertRedirect(route('qb.papers.show', $paper))->assertSessionHasNoErrors();

        $paper->refresh();
        $this->assertSame('Unit test (revised)', $paper->name);
        $this->assertSame(45, $paper->duration_minutes);
        $this->assertSame([$c->id], $paper->questions()->pluck('qb_questions.id')->all());
        $this->assertSame($this->class->id, $paper->class_id);   // class and subject cannot be changed from the edit form
    }

    public function test_an_edit_that_breaks_the_marks_total_is_refused_and_changes_nothing(): void
    {
        $paper = $this->paperWithQuestions();
        $c = $this->question($this->defaultChapter(), 3, ['question_text' => 'Short one']);

        $this->put(route('qb.papers.update', $paper), ['name' => 'Renamed', 'total_marks' => 10, 'question_ids' => [$c->id]])
            ->assertSessionHasErrors('question_ids');
        $this->put(route('qb.papers.update', $paper), ['name' => 'Renamed', 'total_marks' => 10])
            ->assertSessionHasErrors('question_ids');

        $paper->refresh();
        $this->assertSame('Unit test', $paper->name);
        $this->assertSame(2, $paper->questions()->reorder()->count());
    }

    // ------------------------------------------------------------------ guards

    public function test_a_chapter_with_questions_cannot_be_trashed_in_bulk_or_deleted_for_good(): void
    {
        $chapter = $this->chapter('Full chapter');
        $this->question($chapter, 1);
        $empty = $this->chapter('Empty chapter');

        $this->post(route('qb.chapters.bulk'), ['action' => 'delete', 'ids' => [$chapter->id, $empty->id]])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertNull($chapter->fresh()->deleted_at);
        $this->assertSoftDeleted($empty);

        // Even trashed, a chapter that still owns (trashed) questions cannot be removed for good.
        $this->question($chapter, 1)->delete();
        $chapter->questions()->delete();
        $chapter->delete();
        $this->delete(route('qb.chapters.force', $chapter->id))->assertSessionHas('error');
        $this->assertNotNull(QbChapter::withTrashed()->find($chapter->id));
    }

    public function test_a_question_on_a_saved_paper_cannot_be_force_deleted(): void
    {
        $paper = $this->paperWithQuestions();
        $q = $paper->questions()->first();

        $q->delete();
        $this->delete(route('qb.questions.force', $q->id))->assertSessionHas('error');
        $this->assertDatabaseHas('qb_paper_questions', ['qb_question_id' => $q->id]);
    }

    public function test_trashed_chapters_keep_their_name_clash_check(): void
    {
        $this->chapter('Motion')->delete();

        // A new chapter may take the name; the trashed one is renamed out of the way and restores cleanly.
        $this->post(route('qb.chapters.store'), ['class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'name' => 'Motion'])->assertSessionHasNoErrors();
        $old = QbChapter::onlyTrashed()->firstOrFail();
        $this->post(route('qb.chapters.restore', $old->id))->assertSessionHas('status');
        $this->assertNull($old->fresh()->deleted_at);
    }
}
