<?php

namespace App\Http\Middleware;

use App\Support\SchoolTimezone;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the school's configured timezone (Settings > Localization) to
 * every request — mirrors SetLocale's job for language. Without this, the
 * timezone saved there was write-only: config('app.timezone') stayed
 * hardcoded to UTC (see config/app.php), so every now()/Carbon timestamp
 * app-wide (payment "recorded at", attendance marks, message times, print
 * headers, ...) rendered up to several hours off from the school's actual
 * local time, and anything between midnight and the UTC offset could even
 * land on the wrong calendar day.
 *
 * Sets BOTH config('app.timezone') (what Carbon::now()/now() read) and PHP's
 * own default (date(), DateTime()) so nothing bypasses it.
 */
class SetTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        SchoolTimezone::apply();

        return $next($request);
    }
}
