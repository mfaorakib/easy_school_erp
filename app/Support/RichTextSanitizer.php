<?php

namespace App\Support;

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
    private const ALLOWED_TAGS = '<p><br><b><strong><i><em><u><s><strike><h1><h2><h3><h4><h5><h6>'
        .'<ul><ol><li><blockquote><pre><code><a><img><span><div><hr><table><thead><tbody><tr><th><td>';

    /** Attributes kept on any surviving tag. Everything else, including every on* handler, goes. */
    private const ALLOWED_ATTRIBUTES = ['href', 'src', 'alt', 'title', 'width', 'height', 'colspan', 'rowspan', 'style', 'class'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Drop whole elements that carry executable or navigational payloads —
        // strip_tags alone would keep a <script>'s text content as plain text
        // on the page, and leave <iframe>/<object> src attributes behind.
        $html = preg_replace(
            '#<\s*(script|style|iframe|object|embed|form|input|button|link|meta|base|svg|math)\b[^>]*>.*?<\s*/\s*\1\s*>#is',
            '',
            $html
        ) ?? '';

        $html = preg_replace(
            '#<\s*(script|style|iframe|object|embed|form|input|button|link|meta|base|svg|math)\b[^>]*/?>#is',
            '',
            $html
        ) ?? '';

        $html = strip_tags($html, self::ALLOWED_TAGS);

        return self::stripUnsafeAttributes($html);
    }

    /** Rewrite each surviving tag, keeping only allow-listed attributes with safe values. */
    private static function stripUnsafeAttributes(string $html): string
    {
        return preg_replace_callback('#<([a-zA-Z][a-zA-Z0-9]*)\b([^>]*)>#s', function (array $m): string {
            $tag = strtolower($m[1]);
            $kept = [];

            preg_match_all(
                '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)#s',
                $m[2],
                $attrs,
                PREG_SET_ORDER
            );

            foreach ($attrs as $attr) {
                $name = strtolower($attr[1]);
                $value = trim($attr[2], '"\'');

                if (! in_array($name, self::ALLOWED_ATTRIBUTES, true)) {
                    continue;
                }

                // javascript:, vbscript: and data: URLs are script delivery in
                // an href/src; whitespace and entities are used to hide them.
                if (in_array($name, ['href', 'src'], true) && self::isUnsafeUrl($value)) {
                    continue;
                }

                // expression()/url() in a style attribute is the same trick.
                if ($name === 'style' && preg_match('#expression\s*\(|url\s*\(|javascript:#i', $value)) {
                    continue;
                }

                $kept[] = $name.'="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'"';
            }

            return '<'.$tag.($kept ? ' '.implode(' ', $kept) : '').'>';
        }, $html) ?? '';
    }

    private static function isUnsafeUrl(string $value): bool
    {
        $normalised = strtolower(preg_replace('~[\s\x00-\x1F]|&#\w+;?~', '', $value) ?? '');

        // A data: image is how the editor inlines a pasted picture, so it stays.
        if (str_starts_with($normalised, 'data:image/')) {
            return false;
        }

        return (bool) preg_match('#^(javascript|vbscript|data):#', $normalised);
    }
}
