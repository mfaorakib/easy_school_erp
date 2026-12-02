<?php

namespace App\Support;

use Modules\Builder\Models\SiteSetting;
use Modules\Foundation\Services\SettingService;

/**
 * The school's identity as printed on documents and shown in the shell.
 *
 * The name a school types in Settings > General (`school_name`) is the source of
 * truth. The website builder's `site_name` is only a fallback for schools that
 * never filled Settings in, and the app name is the last resort. Before this, every
 * print (marksheet, receipt, certificate, seat plan ...) read the website's
 * `site_name`, so changing the school name in Settings never reached a printout.
 */
final class School
{
    private static ?string $name = null;

    public static function name(): string
    {
        if (self::$name !== null) {
            return self::$name;
        }

        $name = null;
        try {
            $name = app(SettingService::class)->get('school_name');
        } catch (\Throwable) {
            // Settings table missing (fresh install / early boot) - fall through.
        }

        if (! is_string($name) || trim($name) === '') {
            try {
                $name = SiteSetting::current()->site_name;
            } catch (\Throwable) {
                $name = null;
            }
        }

        return self::$name = (is_string($name) && trim($name) !== '') ? trim($name) : (string) config('app.name');
    }

    /** First character of a name, safe for Bangla/Arabic (multibyte). */
    public static function initial(?string $text, string $fallback = '?'): string
    {
        $text = trim((string) $text);

        return $text === '' ? $fallback : mb_strtoupper(mb_substr($text, 0, 1));
    }

    /** Forget the memoised name (tests, and after Settings are saved). */
    public static function flush(): void
    {
        self::$name = null;
    }
}
