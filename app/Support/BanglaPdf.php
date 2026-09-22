<?php

namespace App\Support;

use Illuminate\Http\Response;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Renders a Blade view to a real PDF with Bengali text intact.
 *
 * Why mPDF and not the dompdf already in this project: dompdf has no Indic
 * shaping, so Bengali conjuncts come out as "???????" (verified directly —
 * "শিক্ষার্থীর নাম ষষ্ঠ শ্রেণী" rendered as literal question marks). mPDF ships
 * Indic shaping and renders the same string correctly, which is why the print
 * screens were deliberately HTML-only until now.
 *
 * The HTML print views remain the primary path (a browser is still the most
 * faithful renderer, and "Save as PDF" is free). This exists for the cases a
 * browser cannot serve: attaching a marksheet to an email, or handing a
 * guardian a file to keep.
 */
class BanglaPdf
{
    /**
     * `autoScriptToLang`/`autoLangToFont` are what actually pick a
     * Bengali-capable font per script run, so mixed Bengali/English documents
     * (a Bengali name beside an English grade) both render correctly.
     */
    public static function make(string $html, string $paper = 'A4', string $orientation = 'P'): Mpdf
    {
        // mPDF needs a writable scratch directory; keep it inside storage so it
        // is covered by the same permissions as everything else the app writes.
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        $config = [
            'mode'             => 'utf-8',
            'format'           => $paper.('L' === strtoupper($orientation) ? '-L' : ''),
            'tempDir'          => $tmp,
            'margin_top'       => 10,
            'margin_bottom'    => 10,
            'margin_left'      => 10,
            'margin_right'     => 10,
        ];

        // Deliberately NOT setting autoScriptToLang + autoLangToFont: with BOTH
        // enabled mPDF switches Bengali runs to a font without Indic shaping and
        // "রিফাত" renders as "িরফাত" (the vowel sign jumps in front) — isolated by
        // testing each flag alone, where either one is harmless. mPDF's default
        // font handles Bengali conjuncts correctly, so leave its choice alone.
        // Registering the project's own kalpurush.ttf was also tried and mangles
        // the same way; the browser print views keep using it, the PDF does not.
        $mpdf = new Mpdf($config);

        $mpdf->SetCreator(config('app.name'));

        // The shared print layout links FontAwesome and a webfont with absolute
        // asset() URLs. Left alone, mPDF fetches each one over HTTP — which on a
        // single-threaded server means the request waits on itself and hangs
        // forever, and in production is a needless round trip per PDF. The
        // stylesheet only styles decorative icons, so stripping remote <link>
        // and @font-face sources costs nothing in the PDF (mPDF picks its own
        // Bengali-capable font via autoLangToFont anyway).
        $html = self::stripRemoteAssets($html);

        // Photos, logos and signatures on ID cards/certificates are plain
        // <img src="http://HOST/storage/..."> tags (DocumentService::media()),
        // which is the same self-fetch trap as the stylesheet links above —
        // a bulk batch means dozens of these in one document. Route them to
        // the file directly instead of back through HTTP.
        $html = self::localizeStorageImages($html);

        $mpdf->WriteHTML($html);

        return $mpdf;
    }

    /** A streamed inline PDF response (opens in the browser's viewer). */
    public static function stream(string $html, string $filename, string $paper = 'A4', string $orientation = 'P'): Response
    {
        $pdf = self::make($html, $paper, $orientation)->Output('', Destination::STRING_RETURN);

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.self::safeName($filename).'"',
        ]);
    }

    /** The raw PDF bytes — for mail attachments and stored copies. */
    public static function raw(string $html, string $paper = 'A4', string $orientation = 'P'): string
    {
        return self::make($html, $paper, $orientation)->Output('', Destination::STRING_RETURN);
    }

    /**
     * Strips things that make mPDF render Bengali incorrectly or reach the network:
     *
     *  - stylesheet <link>s and @font-face blocks with http(s) sources: mPDF would
     *    fetch each one, which on a single-threaded server deadlocks the request
     *    against itself and in production is a wasted round trip per PDF.
     *  - every `font-family` declaration: verified by testing each candidate, ANY
     *    named family (Kalpurush, freeserif, freesans, sans-serif, ...) makes mPDF
     *    choose a face without Bengali GSUB shaping, so "রিফাত" renders as "িরফাত"
     *    with the vowel sign moved in front of the consonant. Only mPDF's own
     *    default font shapes conjuncts correctly, so let it decide.
     *
     * Everything else in the print stylesheet (borders, spacing, table layout) is
     * left intact, so the PDF keeps the same structure as the HTML print view.
     */
    private static function stripRemoteAssets(string $html): string
    {
        $html = preg_replace('#<link\b[^>]*https?://[^>]*>#i', '', $html) ?? $html;
        $html = preg_replace('#@font-face\s*\{[^}]*\}#i', '', $html) ?? $html;

        // Both the CSS property and any inline style="font-family:...".
        return preg_replace('#font-family\s*:[^;}"\']*(;|(?=[}"\']))#i', '', $html) ?? $html;
    }

    /**
     * Rewrites <img src="http(s)://ANY-HOST/storage/xyz.jpg"> (this app's own
     * public-disk URLs, e.g. from DocumentService::media()) to the file's real
     * path on disk, so mPDF reads it directly instead of over HTTP — the same
     * self-fetch deadlock stripRemoteAssets() already avoids for stylesheets/
     * fonts, but this one can't just be dropped: a missing photo/logo/
     * signature is a visible gap on a printed ID card, not a decorative loss.
     *
     * Matches on the `/storage/` path segment rather than a specific host:
     * asset()/Storage::url() build the URL from the ACTUAL incoming request's
     * host (e.g. http://127.0.0.1:8000 under `php artisan serve`), which does
     * not necessarily match config('app.url') (e.g. http://localhost from
     * .env) — matching only the configured host missed the real URL entirely
     * and let the self-fetch deadlock straight through.
     *
     * A file that no longer exists on disk is left as its original URL — mPDF
     * will simply fail to fetch it (same as today), rather than being pointed
     * at a path guaranteed not to exist.
     */
    private static function localizeStorageImages(string $html): string
    {
        $publicRoot = storage_path('app/public/');

        return preg_replace_callback(
            '#(<img\b[^>]*\bsrc=["\'])https?://[^/"\']+/storage/([^"\']*)(["\'])#i',
            function ($m) use ($publicRoot) {
                $relative = urldecode($m[2]);
                $path = $publicRoot.$relative;
                $real = realpath($path);

                return $real ? $m[1].'file://'.str_replace('\\', '/', $real).$m[3] : $m[0];
            },
            $html,
        ) ?? $html;
    }

    /** Keeps a Bengali document title from producing an unusable filename. */
    private static function safeName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?: 'document';

        return trim($name, '-').(str_ends_with($name, '.pdf') ? '' : '.pdf');
    }
}
