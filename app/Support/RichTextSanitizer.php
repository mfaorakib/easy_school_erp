<?php

namespace App\Support;

use Modules\Builder\Support\RichText;

/**
 * Strips scripting out of rich-text the CMS renders unescaped.
 *
 * The public site prints these block bodies raw, because they are meant to
 * carry formatting. That also meant whoever could edit a page could leave a
 * <script> on the school's public homepage, to run in the browser of every
 * visitor — including an admin who opens the site later, whose session is
 * then worth stealing. Page editing is already limited to admins, so this is
 * defence in depth rather than the only guard.
 *
 * The allow-list is deliberately the editor's own toolbar (bold, italic,
 * underline, headings, quotes, lists, links, images) plus what pasted content
 * reasonably brings with it. Anything else is dropped, so a "Raw HTML" block
 * — whose whole point is arbitrary markup — must NOT be passed through here.
 */
class RichTextSanitizer
{
    /**
     * Kept for callers of the old name. The sanitising itself lives in
     * Modules\Builder\Support\RichText, which fixed two faults this version had:
     * it re-encoded `&` on every save (so a link's query string grew `&amp;amp;...`)
     * and could take very long on input with many unclosed tags.
     */
    public static function clean(?string $html): string
    {
        return RichText::clean($html);
    }
}
