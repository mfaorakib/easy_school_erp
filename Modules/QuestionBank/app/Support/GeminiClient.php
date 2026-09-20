<?php

namespace Modules\QuestionBank\Support;

use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around Google's Gemini `generateContent` REST endpoint —
 * https://ai.google.dev/api/generate-content — verified against the
 * official docs' own curl example:
 *
 *   POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key=API_KEY
 *   {"contents":[{"parts":[{"text": "..."}]}]}
 *   -> candidates[0].content.parts[0].text
 *
 * Deliberately does NOT use Gemini's `responseSchema` structured-output
 * option — different doc pages describe conflicting shapes for it (some
 * show it under `generationConfig`, a newer page shows an entirely
 * different `/v1beta/interactions` endpoint with different field names),
 * so relying on it risked shipping a call that silently doesn't do what's
 * intended. Instead the prompt itself asks for raw JSON and
 * AiQuestionGeneratorService parses the response text defensively. This
 * has NOT been exercised against a real API key — verify with a real
 * request before trusting it.
 */
class GeminiClient
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gemini-2.0-flash',
        private readonly int $timeoutSeconds = 60,
    ) {}

    public function generate(string $prompt): string
    {
        if ($this->apiKey === '') {
            throw new GeminiException('No Gemini API key configured — add one under Question Bank Settings.');
        }

        $response = Http::timeout($this->timeoutSeconds)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key={$this->apiKey}", [
                'contents' => [
                    ['parts' => [['text' => $prompt]]],
                ],
            ]);

        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new GeminiException("Gemini API request failed ({$response->status()}): {$message}");
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            $blockReason = $response->json('promptFeedback.blockReason');
            throw new GeminiException(
                $blockReason
                    ? "Gemini declined to answer (reason: {$blockReason})."
                    : 'Gemini returned an empty/unexpected response shape.'
            );
        }

        return $text;
    }
}
