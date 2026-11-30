<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\QuestionBank\Jobs\GenerateQuestionsFromPdfJob;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;
use Modules\QuestionBank\Services\AiQuestionGeneratorService;
use Modules\QuestionBank\Tests\QuestionBankTestCase;
use ReflectionMethod;

class PdfUploadTest extends QuestionBankTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
    }

    private function upload(array $overrides = []): array
    {
        return $overrides + [
            'qb_chapter_id' => $this->defaultChapter()->id,
            'file' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            'question_type' => 'mixed',
            'requested_count' => 5,
            'difficulty' => 'mixed',
        ];
    }

    public function test_a_valid_upload_is_stored_and_queued(): void
    {
        $this->post('/question-bank/uploads', $this->upload())->assertSessionHasNoErrors();

        $this->assertSame(1, QbPdfUpload::count());
        Queue::assertPushed(GenerateQuestionsFromPdfJob::class);
    }

    public function test_a_deleted_chapter_is_a_form_error_not_a_404(): void
    {
        $chapter = $this->chapter();
        $chapter->delete();

        $this->post('/question-bank/uploads', $this->upload(['qb_chapter_id' => $chapter->id]))->assertSessionHasErrors('qb_chapter_id');

        $this->assertSame(0, QbPdfUpload::count());
    }

    public function test_the_size_type_and_count_limits_hold(): void
    {
        $this->post('/question-bank/uploads', $this->upload(['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]))
            ->assertSessionHasErrors('file');
        $this->post('/question-bank/uploads', $this->upload(['file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')]))
            ->assertSessionHasErrors('file');
        $this->post('/question-bank/uploads', $this->upload(['requested_count' => 31]))->assertSessionHasErrors('requested_count');
        $this->post('/question-bank/uploads', $this->upload(['requested_count' => 0]))->assertSessionHasErrors('requested_count');

        $this->assertSame(0, QbPdfUpload::count());
    }

    public function test_a_very_long_file_name_is_not_a_500(): void
    {
        $name = str_repeat('a', 300).'.pdf';

        $this->post('/question-bank/uploads', $this->upload(['file' => UploadedFile::fake()->create($name, 10, 'application/pdf')]))
            ->assertSessionHasNoErrors();

        $this->assertSame(255, mb_strlen(QbPdfUpload::firstOrFail()->original_filename));
    }

    // ------------------------------------------------- AI response hardening

    private function ai(array $item, QbPdfUpload $upload): bool
    {
        $method = new ReflectionMethod(AiQuestionGeneratorService::class, 'createQuestion');

        return $method->invoke(app(AiQuestionGeneratorService::class), $item, $upload);
    }

    private function aiUpload(): QbPdfUpload
    {
        $chapter = $this->defaultChapter();

        return QbPdfUpload::create([
            'class_id' => $chapter->class_id, 'subject_id' => $chapter->subject_id, 'qb_chapter_id' => $chapter->id,
            'file_path' => 'x.pdf', 'original_filename' => 'x.pdf', 'question_type' => 'mixed',
            'requested_count' => 5, 'difficulty' => 'mixed', 'status' => 'processing',
        ]);
    }

    public function test_an_ai_item_with_absurd_marks_is_clamped_instead_of_failing_the_whole_upload(): void
    {
        $upload = $this->aiUpload();

        $this->assertTrue($this->ai(['type' => 'theory', 'question' => 'Q?', 'answer' => 'A', 'marks' => 100000], $upload));

        $this->assertSame(100, QbQuestion::firstOrFail()->marks);
    }

    public function test_an_ai_mcq_with_unusable_options_is_skipped_not_fatal(): void
    {
        $upload = $this->aiUpload();

        $this->assertFalse($this->ai(['type' => 'mcq', 'question' => 'Q?', 'options' => ['A', ['nested'], 'C'], 'correct_option_index' => 0], $upload));
        $this->assertFalse($this->ai(['type' => 'mcq', 'question' => 'Q?', 'options' => ['A', str_repeat('x', 300)], 'correct_option_index' => 0], $upload));
        $this->assertTrue($this->ai(['type' => 'mcq', 'question' => 'Q?', 'options' => ['A', 'B'], 'correct_option_index' => 1], $upload));

        $this->assertSame(1, QbQuestion::count());
        $this->assertSame(2, QbQuestionOption::count());
    }
}
