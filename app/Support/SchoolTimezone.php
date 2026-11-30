<?php

namespace App\Support;

use Modules\Settings\Services\SettingsService;

/**
 * Puts the school's configured timezone (Settings > Localization) into effect.
 *
 * Web requests did this through the SetTimezone middleware, but the scheduler, the
 * queue worker and artisan commands never pass through a request, so they ran in
 * UTC. Timestamps written by a scheduled job (a biometric sync, a fee reminder)
 * were then hours away from the same kind of timestamp written from the browser,
 * and "is this device due for sync yet" compared the two. Every entry point now
 * goes through here.
 */
class SchoolTimezone
{
    public static function apply(): void
    {
        try {
            $timezone = app(SettingsService::class)->get('timezone', config('app.timezone'));
        } catch (\Throwable) {
            return; // no database yet (fresh install, mid-migration): keep the default
        }

        if (is_string($timezone) && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($timezone);
            config(['app.timezone' => $timezone]);
        }
    }
}
