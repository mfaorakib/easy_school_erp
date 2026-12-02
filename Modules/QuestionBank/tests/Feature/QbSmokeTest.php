<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Tests\QuestionBankTestCase;

/** Blade errors are invisible to everything but a render: GET every page of the module as super-admin. */
class QbSmokeTest extends QuestionBankTestCase
{
    public function test_every_page_renders(): void
    {
        $chapter = $this->chapter('Motion');
        $theory = $this->question($chapter, 4, ['question_text' => 'Define velocity']);
        $mcq = $this->question($chapter, 6, ['type' => 'mcq', 'question_text' => 'Which is a vector?', 'answer_text' => 'Velocity', 'is_approved' => false, 'source' => 'ai']);
        $mcq->options()->createMany([
            ['option_text' => 'Speed', 'is_correct' => false, 'position' => 0],
            ['option_text' => 'Velocity', 'is_correct' => true, 'position' => 1],
        ]);
        $paper = QbPaper::create($this->paperPost(['name' => 'Unit test', 'total_marks' => 10]) + ['exam_date' => null]);
        $paper->questions()->attach([$theory->id => ['position' => 0], $mcq->id => ['position' => 1]]);
        $upload = QbPdfUpload::create([
            'class_id' => $chapter->class_id, 'subject_id' => $chapter->subject_id, 'qb_chapter_id' => $chapter->id,
            'file_path' => 'x.pdf', 'original_filename' => 'ch1.pdf', 'question_type' => 'mixed',
            'requested_count' => 5, 'difficulty' => 'mixed', 'status' => 'completed',
        ]);
        $mcq->update(['qb_pdf_upload_id' => $upload->id]);

        $cls = '?class_id='.$this->class->id.'&subject_id='.$this->subject->id;

        $urls = [
            '/question-bank/chapters', '/question-bank/chapters?trashed=1&q=mot', '/question-bank/chapters/create',
            "/question-bank/chapters/{$chapter->id}", "/question-bank/chapters/{$chapter->id}/edit",

            '/question-bank/questions', '/question-bank/questions?trashed=1&type=mcq&status=pending&q=vector', '/question-bank/questions/create',
            "/question-bank/questions/{$theory->id}", "/question-bank/questions/{$theory->id}/edit",
            "/question-bank/questions/{$mcq->id}", "/question-bank/questions/{$mcq->id}/edit",

            '/question-bank/uploads', '/question-bank/uploads?trashed=1&status=failed', '/question-bank/uploads/create',
            "/question-bank/uploads/{$upload->id}",

            '/question-bank/papers', '/question-bank/papers?trashed=1&class_id='.$this->class->id,
            '/question-bank/papers/create', '/question-bank/papers/create'.$cls,
            "/question-bank/papers/{$paper->id}", "/question-bank/papers/{$paper->id}/edit", "/question-bank/papers/{$paper->id}/print",

            '/question-bank/paper-template', '/question-bank/settings',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/question-bank/questions')->assertSee('Define velocity')->assertSee('Approve');
        $this->post('/question-bank/paper-template/preview', ['accent_color' => '#112233'])->assertOk();
    }
}
