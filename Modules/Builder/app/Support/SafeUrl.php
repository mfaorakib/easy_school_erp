<?php

namespace Modules\Builder\Support;

/**
 * One definition of "a link we are willing to print into an href / src".
 *
 * Editors type URLs into plain text boxes (button targets, menu items, social
 * links, the map embed, ...) and the public site prints them back into
 * attributes. Escaping stops them breaking out of the attribute, but it does
 * nothing about the scheme: `javascript:` and `data:` URLs run script when the
 * link is clicked, and in an <iframe src> they run on page load. So the scheme
 * is allow-listed - never deny-listed - and the same check is used on save
 * (validation) and again at render time for rows stored before it existed.
 */
final class SafeUrl
{
    /** Schemes an ordinary link may use. */
    public const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Schemes an embedded frame / media file may use. */
    public const EMBED_SCHEMES = ['http', 'https'];

    private const MAX_LENGTH = 2048;

    /**
     * @param  array<int,string>  $schemes  allowed absolute-URL schemes
     * @param  bool  $allowRelative  allow "/path", "#anchor" and scheme-less values
     */
    public static function isSafe(?string $value, array $schemes = self::LINK_SCHEMES, bool $allowRelative = true): bool
    {
        if ($value === null) {
            return false;
        }

        $value = trim($value);

        if ($value === '' || strlen($value) > self::MAX_LENGTH) {
            return false;
        }

        // Browsers ignore tabs, newlines and other control characters inside a
        // URL, so "java\nscript:" is a javascript: URL. Compare what the
        // browser will see, not what was typed.
        $seen = preg_replace('/[\x00-\x20\x7f]+/u', '', $value);

        if ($seen === null || $seen === '') {
            return false; // invalid UTF-8, or nothing but whitespace
        }

        // "//host/x" and "\\host\x" (browsers treat \ as /) leave the site
        // without declaring a scheme at all.
        if (preg_match('#^[/\\\\]{2}#', $seen) === 1) {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $seen, $m) === 1) {
            return in_array(strtolower($m[1]), $schemes, true);
        }

        return $allowRelative;
    }

    /** The value if it is safe, else the fallback. Used when rendering. */
    public static function sanitize(?string $value, string $fallback = '#', array $schemes = self::LINK_SCHEMES, bool $allowRelative = true): string
    {
        return self::isSafe($value, $schemes, $allowRelative) ? trim((string) $value) : $fallback;
    }
}
