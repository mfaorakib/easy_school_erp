<?php

namespace Modules\QuestionBank\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\OnlineExam\Tests\Support\TrashLifecycle;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/** AI PDF uploads: the same trash contract - and the stored PDF goes only with a permanent delete. */
class QbUploadTrashTest extends QuestionBankTestCase
{
    use TrashLifecycle;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function routeBase(): string
    {
        return 'qb.uploads';
    }

    protected function viewVar(): string
    {
        return 'uploads';
    }

    protected function model(): string
    {
        return QbPdfUpload::class;
    }

    protected function make(string $name): Model
    {
        $chapter = $this->defaultChapter();
        Storage::disk('local')->put('question-bank-pdfs/'.md5($name).'.pdf', '%PDF-1.4');

        return QbPdfUpload::create([
            'class_id' => $chapter->class_id, 'subject_id' => $chapter->subject_id, 'qb_chapter_id' => $chapter->id,
            'file_path' => 'question-bank-pdfs/'.md5($name).'.pdf', 'original_filename' => $name.'.pdf',
            'question_type' => 'mixed', 'requested_count' => 5, 'difficulty' => 'mixed', 'status' => 'completed',
        ]);
    }

    public function test_the_pdf_is_kept_while_the_upload_is_in_the_trash_and_removed_with_it_for_good(): void
    {
        $upload = $this->make('Keep me');

        $this->delete(route('qb.uploads.destroy', $upload))->assertRedirect();
        Storage::disk('local')->assertExists($upload->file_path);

        $this->delete(route('qb.uploads.force', $upload->id))->assertSessionHas('status');
        Storage::disk('local')->assertMissing($upload->file_path);
    }
}
