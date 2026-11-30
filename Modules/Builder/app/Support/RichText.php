<?php

namespace Modules\Builder\Support;

/**
 * Strips scripting out of rich text the CMS renders unescaped.
 *
 * The public site prints these block bodies raw, because they are meant to
 * carry formatting. That also meant whoever could edit a page could leave a
 * <script> on the school's public homepage, to run in the browser of every
 * visitor - including an admin who opens the site later, whose session is
 * then worth stealing. Page editing is already limited to admins, so this is
 * defence in depth rather than the only guard.
 *
 * The allow-list is deliberately the editor's own toolbar (bold, italic,
 * underline, headings, quotes, lists, links, images) plus what pasted content
 * reasonably brings with it. Anything else is dropped, so a "Raw HTML" block
 * - whose whole point is arbitrary markup - must NOT be passed through here.
 *
 * Two properties matter beyond "no script gets through":
 *
 *  - Idempotent. clean(clean($x)) === clean($x). The editor re-submits whatever
 *    it was given, so a sanitizer that re-escapes its own output (turning
 *    `&amp;` into `&amp;amp;`) corrupts every link with a query string a little
 *    more each time the block is saved. Attribute values are therefore decoded
 *    before they are checked and re-encoded exactly once.
 *  - Linear time. Dangerous elements are cut out with a single forward scan;
 *    a regex of the `<script>.*?</script>` shape rescans to the end of the
 *    input for every unclosed opener, which is quadratic.
 *
 * This supersedes App\Support\RichTextSanitizer for the Builder, which had both
 * problems.
 */
final class RichText
{
    private const ALLOWED_TAGS = '<p><br><b><strong><i><em><u><s><strike><h1><h2><h3><h4><h5><h6>'
        .'<ul><ol><li><blockquote><pre><code><a><img><span><div><hr><table><thead><tbody><tr><th><td>';

    /** Attributes kept on any surviving tag. Everything else, including every on* handler, goes. */
    private const ALLOWED_ATTRIBUTES = ['href', 'src', 'alt', 'title', 'width', 'height', 'colspan', 'rowspan', 'style', 'class'];

    /** Elements removed together with everything inside them. */
    private const DANGEROUS = 'script|style|iframe|object|embed|form|input|button|link|meta|base|svg|math';

    /** Of those, the ones that have no closing tag. */
    private const VOID = ['input', 'link', 'meta', 'base', 'embed'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $html = str_replace("\0", '', $html);

        // Removing an element can splice the text on either side of it into a
        // new one (`<scr<script></script>ipt>`), so go round until stable.
        for ($pass = 0; $pass < 5; $pass++) {
            $next = self::dropDangerousElements($html);

            if ($next === $html) {
                break;
            }

            $html = $next;
        }

        $html = self::stripUnsafeAttributes(strip_tags($html, self::ALLOWED_TAGS));

        // Whatever was left may have been nothing but whitespace once the
        // markup is gone; treat that the same as an empty field so a second
        // pass agrees with the first.
        return trim($html) === '' ? '' : $html;
    }

    /** Cut each dangerous element (and its contents) out in one forward scan. */
    private static function dropDangerousElements(string $html): string
    {
        $pattern = '#<\s*('.self::DANGEROUS.')\b#i';
        $length = strlen($html);
        $out = '';
        $offset = 0;

        while ($offset < $length && preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $m[0][1];
            $name = strtolower($m[1][0]);
            $out .= substr($html, $offset, $start - $offset);

            $tagEnd = strpos($html, '>', $start);

            if ($tagEnd === false) {
                // An unterminated tag: a browser would treat the rest as part of it.
                $offset = $length;
                break;
            }

            $selfClosing = $html[$tagEnd - 1] === '/';

            if (in_array($name, self::VOID, true) || ($selfClosing && in_array($name, ['svg', 'math'], true))) {
                $offset = $tagEnd + 1;

                continue;
            }

            if (preg_match('#<\s*/\s*'.$name.'\b[^>]*>#i', $html, $c, PREG_OFFSET_CAPTURE, $tagEnd + 1) === 1) {
                $offset = $c[0][1] + strlen($c[0][0]);
            } else {
                // Never closed: the element swallows the rest of the document.
                $offset = $length;
            }
        }

        return $out.substr($html, min($offset, $length));
    }

    /** Rewrite each surviving tag, keeping only allow-listed attributes with safe values. */
    private static function stripUnsafeAttributes(string $html): string
    {
        // Quote-aware: a `>` inside a quoted attribute value does not end the tag.
        $tag = '#<([a-zA-Z][a-zA-Z0-9]*)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*+)>#s';

        return preg_replace_callback($tag, function (array $m): string {
            $name = strtolower($m[1]);
            $kept = [];

            preg_match_all(
                '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)#s',
                $m[2],
                $attrs,
                PREG_SET_ORDER
            );

            foreach ($attrs as $attr) {
                $attrName = strtolower($attr[1]);

                if (! in_array($attrName, self::ALLOWED_ATTRIBUTES, true)) {
                    continue;
                }

                // Decode first: what the browser will act on is the decoded
                // value, so that is what has to pass the checks. Encoding it
                // again below is then exact, and repeatable.
                $value = html_entity_decode(self::unquote($attr[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if ($attrName === 'href' && ! self::isSafeLink($value)) {
                    continue;
                }

                if ($attrName === 'src' && ! self::isSafeSource($value)) {
                    continue;
                }

                // expression()/url() and layout-breaking positioning in a style attribute.
                if ($attrName === 'style' && preg_match('#expression\s*\(|url\s*\(|javascript:|@import|behavior\s*:|-moz-binding|position\s*:\s*(?:fixed|sticky|absolute)#i', $value) === 1) {
                    continue;
                }

                $kept[] = $attrName.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
            }

            return '<'.$name.($kept ? ' '.implode(' ', $kept) : '').'>';
        }, $html) ?? '';
    }

    private static function unquote(string $raw): string
    {
        $first = $raw[0] ?? '';

        if (($first === '"' || $first === "'") && strlen($raw) >= 2 && str_ends_with($raw, $first)) {
            return substr($raw, 1, -1);
        }

        return $raw;
    }

    /** What the browser sees once whitespace/control characters inside the URL are ignored. */
    private static function normalise(string $value): string
    {
        return strtolower(preg_replace('/[\x00-\x20\x7f]+/u', '', $value) ?? '');
    }

    /** Links: web, mail, phone, or relative. Anything with another scheme is out. */
    private static function isSafeLink(string $value): bool
    {
        $seen = self::normalise($value);

        if ($seen === '') {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/', $seen, $m) === 1) {
            return in_array($m[1], ['http', 'https', 'mailto', 'tel'], true);
        }

        return true;
    }

    /** Image sources: web or relative, or an inlined raster picture (how the editor stores a pasted image). */
    private static function isSafeSource(string $value): bool
    {
        $seen = self::normalise($value);

        if ($seen === '') {
            return false;
        }

        if (preg_match('#^data:image/(?:png|gif|jpe?g|webp|bmp);#', $seen) === 1) {
            return true;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/', $seen, $m) === 1) {
            return in_array($m[1], ['http', 'https'], true);
        }

        return true;
    }
}
