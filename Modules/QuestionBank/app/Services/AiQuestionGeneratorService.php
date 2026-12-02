<?php

namespace Modules\QuestionBank\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;
use Modules\QuestionBank\Support\AiErrors;
use Modules\QuestionBank\Support\GeminiClient;
use Modules\QuestionBank\Support\GeminiException;
use Modules\Settings\Services\SettingsService;

/**
 * Every question this produces is saved with source=ai, is_approved=false —
 * a teacher must review and approve each one (via QbQuestionController)
 * before it's usable in a paper. Gemini can still get facts wrong or
 * misjudge difficulty, so nothing here ever auto-approves.
 */
class AiQuestionGeneratorService
{
    public function __construct(
        private readonly PdfTextExtractorService $extractor,
        private readonly SettingsService $settings,
    ) {}

    /** @throws GeminiException|\RuntimeException */
    public function generateFromUpload(QbPdfUpload $upload): int
    {
        $upload->update(['status' => 'processing', 'error_message' => null]);

        try {
            $text = $this->extractor->extractText(Storage::disk('local')->path($upload->file_path));
            $prompt = $this->buildPrompt($text, $upload);

            $client = $this->makeClient();
            $raw = $client->generate($prompt);
            $items = $this->parseJsonArray($raw);

            $created = 0;
            foreach ($items as $item) {
                if ($this->createQuestion($item, $upload)) {
                    $created++;
                }
            }

            if ($created === 0) {
                throw new \RuntimeException('Gemini responded, but none of the returned items were usable (see logs for the raw response).');
            }

            $upload->update(['status' => 'completed']);

            return $created;
        } catch (\Throwable $e) {
            // The screen shows AiErrors::friendly(); the raw text (minus any API key) stays on the row
            // and in the log for whoever has to diagnose it.
            Log::warning('Question generation failed for upload #'.$upload->id.': '.AiErrors::scrub($e->getMessage()));
            $upload->update(['status' => 'failed', 'error_message' => AiErrors::scrub($e->getMessage())]);
            throw $e;
        }
    }

    private function makeClient(): GeminiClient
    {
        $apiKey = (string) $this->settings->get('qb_gemini_api_key', '');
        $model = (string) $this->settings->get('qb_gemini_model', 'gemini-2.0-flash');

        return new GeminiClient($apiKey, $model);
    }

    private function buildPrompt(string $sourceText, QbPdfUpload $upload): string
    {
        $sourceText = Str::limit($sourceText, 20000, '');

        $typeInstruction = match ($upload->question_type) {
            'mcq' => 'Every item must have "type": "mcq".',
            'theory' => 'Every item must have "type": "theory".',
            default => 'Mix "type": "mcq" and "type": "theory" items.',
        };

        $difficultyInstruction = $upload->difficulty === 'mixed'
            ? 'Vary "difficulty" across "easy", "medium", and "hard".'
            : "Every item must have \"difficulty\": \"{$upload->difficulty}\".";

        return <<<PROMPT
You are helping a school teacher write exam questions from a textbook chapter.

Read the SOURCE TEXT below and generate exactly {$upload->requested_count} exam questions
based only on facts actually present in it. {$typeInstruction} {$difficultyInstruction}

Respond with ONLY a raw JSON array — no markdown code fences, no explanation before or after.
Each array item must be one of these two exact shapes:

MCQ item:
{"type": "mcq", "question": "...", "options": ["...", "...", "...", "..."], "correct_option_index": 0, "marks": 1, "difficulty": "easy"}
- "options" must have exactly 4 plausible choices, only one clearly correct.
- "correct_option_index" is the 0-based index into "options" of the correct one.

Theory item:
{"type": "theory", "question": "...", "answer": "...", "marks": 5, "difficulty": "medium"}
- "answer" must be a complete model answer a teacher could use for marking, not just a one-word hint.

SOURCE TEXT:
"""
{$sourceText}
"""
PROMPT;
    }

    /** @return array<int, array<string, mixed>> */
    private function parseJsonArray(string $raw): array
    {
        $cleaned = trim($raw);
        // Models sometimes wrap JSON in ```json ... ``` despite instructions not to.
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $cleaned) ?? $cleaned;

        $decoded = json_decode($cleaned, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Could not parse a JSON array out of the AI response: '.Str::limit($raw, 300));
        }

        return $decoded;
    }

    private function createQuestion(array $item, QbPdfUpload $upload): bool
    {
        $type = $item['type'] ?? null;
        $question = Str::limit(trim((string) ($item['question'] ?? '')), 10000, '');
        // qb_questions.marks is a tinyint and the form caps it at 100; the model can
        // return anything, and one out-of-range value would fail the whole upload.
        $marks = min(100, max(1, (int) ($item['marks'] ?? 1)));
        $difficulty = in_array($item['difficulty'] ?? null, ['easy', 'medium', 'hard'], true) ? $item['difficulty'] : 'medium';

        if ($question === '') {
            return false;
        }

        if ($type === QbQuestion::TYPE_MCQ) {
            $options = $item['options'] ?? [];
            $correctIndex = $item['correct_option_index'] ?? null;
            if (! is_array($options) || count($options) < 2 || count($options) > 10 || ! is_int($correctIndex) || ! isset($options[$correctIndex])) {
                return false;
            }
            // Option text is a VARCHAR(255) and must be plain text; anything else is a bad item, not a crash.
            $options = array_values($options);
            if (! isset($options[$correctIndex]) || count(array_filter($options, fn ($o) => is_string($o) && trim($o) !== '' && mb_strlen($o) <= 255)) !== count($options)) {
                return false;
            }

            $q = QbQuestion::create([
                'qb_chapter_id' => $upload->qb_chapter_id,
                'class_id' => $upload->class_id,
                'subject_id' => $upload->subject_id,
                'type' => QbQuestion::TYPE_MCQ,
                'question_text' => $question,
                'answer_text' => (string) $options[$correctIndex],
                'marks' => $marks,
                'difficulty' => $difficulty,
                'source' => 'ai',
                'is_approved' => false,
                'qb_pdf_upload_id' => $upload->id,
                'created_by' => $upload->created_by,
            ]);

            foreach (array_values($options) as $i => $optionText) {
                QbQuestionOption::create([
                    'qb_question_id' => $q->id,
                    'option_text' => (string) $optionText,
                    'is_correct' => $i === $correctIndex,
                    'position' => $i,
                ]);
            }

            return true;
        }

        if ($type === QbQuestion::TYPE_THEORY) {
            $answer = Str::limit(trim((string) ($item['answer'] ?? '')), 10000, '');
            if ($answer === '') {
                return false;
            }

            QbQuestion::create([
                'qb_chapter_id' => $upload->qb_chapter_id,
                'class_id' => $upload->class_id,
                'subject_id' => $upload->subject_id,
                'type' => QbQuestion::TYPE_THEORY,
                'question_text' => $question,
                'answer_text' => $answer,
                'marks' => $marks,
                'difficulty' => $difficulty,
                'source' => 'ai',
                'is_approved' => false,
                'qb_pdf_upload_id' => $upload->id,
                'created_by' => $upload->created_by,
            ]);

            return true;
        }

        return false;
    }
}
