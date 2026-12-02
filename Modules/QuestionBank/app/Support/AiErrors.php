<?php

namespace Modules\QuestionBank\Support;

use Illuminate\Support\Str;

/**
 * Turns whatever went wrong while generating questions from a PDF into a sentence a
 * teacher can act on (QA AI-1: "Unable to find startxref 0" and "Gemini API request
 * failed (400): {...}" used to be shown verbatim).
 *
 * The raw text is still kept on the upload row (scrubbed of API keys) and logged, so
 * an administrator can read it; only the screen shows the friendly version.
 */
final class AiErrors
{
    /** The message as it is safe to store: no API key, bounded length. */
    public static function scrub(string $raw): string
    {
        $raw = preg_replace('/([?&]key=)[^&\s"\']+/i', '$1***', $raw) ?? $raw;

        return Str::limit(trim($raw), 1500, '…');
    }

    /** A translated, human-readable reason for a failed upload; '' when there is none. */
    public static function friendly(?string $raw): string
    {
        $m = trim((string) $raw);

        if ($m === '') {
            return '';
        }

        $l = strtolower($m);

        return match (true) {
            str_contains($l, 'no extractable text') => __('a6.ai_pdf_no_text'),
            str_contains($l, 'startxref') || str_contains($l, 'xref') || str_contains($l, 'secured pdf')
                || str_contains($l, 'invalid object') || str_contains($l, 'missing catalog')
                || str_contains($l, 'object list') || str_contains($l, 'not a valid pdf')
                || str_contains($l, 'malformed') || str_contains($l, 'encrypt')
                || str_contains($l, 'pdfparser') || str_contains($l, 'stream') && str_contains($l, 'pdf') => __('a6.ai_pdf_unreadable'),
            str_contains($l, 'no gemini api key') => __('a6.ai_no_key'),
            str_contains($l, '(429)') || str_contains($l, 'quota') || str_contains($l, 'rate limit') => __('a6.ai_quota'),
            str_contains($l, '(400)') && (str_contains($l, 'api key') || str_contains($l, 'api_key')) => __('a6.ai_key_rejected'),
            str_contains($l, '(401)') || str_contains($l, '(403)') => __('a6.ai_key_rejected'),
            preg_match('/\(5\d\d\)/', $l) === 1 => __('a6.ai_unavailable'),
            str_contains($l, 'curl error') || str_contains($l, 'timed out') || str_contains($l, 'could not resolve') || str_contains($l, 'could not connect') || str_contains($l, 'connection refused') => __('a6.ai_unreachable'),
            str_contains($l, 'declined to answer') => __('a6.ai_declined'),
            str_contains($l, 'could not parse a json') || str_contains($l, 'empty/unexpected response') => __('a6.ai_bad_response'),
            str_contains($l, 'none of the returned items') => __('a6.ai_no_usable'),
            default => __('a6.ai_generic'),
        };
    }
}
