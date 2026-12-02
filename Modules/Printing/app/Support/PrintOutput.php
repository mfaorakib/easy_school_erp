<?php

namespace Modules\Printing\Support;

use App\Support\BanglaPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The one place a Printing page decides "browser print page or PDF file".
 *
 * Every generated document renders the same Blade view either way. The browser
 * page is the default (a browser shapes Bengali best and "Save as PDF" is free);
 * `?format=pdf` streams a real file for the cases a browser cannot serve -
 * emailing or archiving a batch.
 *
 * The print layout shows a Print and a Download PDF button; the PDF button
 * re-sends the same request with `?format=pdf` (see {@see self::pdfFields()}).
 */
final class PrintOutput
{
    /**
     * @param  string  $orientation  'P' portrait or 'L' landscape (the tabulation grid)
     */
    public static function respond(Request $request, View $view, string $filename, string $orientation = 'P'): View|Response
    {
        if ($request->get('format') !== 'pdf') {
            return $view;
        }

        // A few hundred cards or sheets is a long mPDF run; the default web
        // time limit would cut it off half-way through the file.
        // Only where a limit exists (web): in the CLI it is unlimited, and imposing 180s there
        // killed whole test runs that went on past it.
        if ((int) ini_get('max_execution_time') > 0) {
            @set_time_limit(max(180, (int) ini_get('max_execution_time')));
        }

        // `forPdf` tells the layout to leave its on-screen toolbar out of the file.
        return BanglaPdf::stream(self::forMpdf($view->with('forPdf', true)->render()), $filename, 'A4', $orientation);
    }

    /**
     * The print stylesheets say `@page{size:A4;...}` for the browser. mPDF reads a size inside
     * @page as a page-size change at every page break and then never stops adding pages (one
     * admit-card batch came out as 2,200 blank pages). The paper and orientation are already set
     * by BanglaPdf, so the `size` declaration is simply dropped for the file.
     */
    public static function forMpdf(string $html): string
    {
        return preg_replace('/(@page[^{}]*\{[^{}]*?)\bsize\s*:[^;}]*;?/i', '$1', $html) ?? $html;
    }

    /**
     * The posted fields of the current request as flat name => value pairs
     * (`holder_ids[0]`, `all`, ...), so the Download PDF button can post the same
     * selection again. The CSRF token is left out - the layout adds a fresh one.
     *
     * @return array<string,string>
     */
    public static function pdfFields(Request $request): array
    {
        $out = [];

        $walk = function ($value, string $name) use (&$walk, &$out) {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    $walk($v, $name.'['.$k.']');
                }

                return;
            }

            if (is_scalar($value) || $value === null) {
                $out[$name] = (string) $value;
            }
        };

        foreach ($request->post() as $key => $value) {
            if ($key === '_token' || $key === 'format') {
                continue;
            }
            $walk($value, (string) $key);
        }

        return $out;
    }
}
