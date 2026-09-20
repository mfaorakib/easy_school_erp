<?php

namespace Modules\QuestionBank\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Services\AiQuestionGeneratorService;

class GenerateQuestionsFromPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 1; // an AI/quota failure isn't fixed by blindly retrying; the teacher can re-upload

    public function __construct(private readonly int $uploadId) {}

    public function handle(AiQuestionGeneratorService $generator): void
    {
        $upload = QbPdfUpload::find($this->uploadId);
        if (! $upload) {
            return;
        }

        try {
            $generator->generateFromUpload($upload);
        } catch (\Throwable) {
            // Already recorded on the upload row (status=failed, error_message)
            // by the service itself — nothing more to do here.
        }
    }
}
