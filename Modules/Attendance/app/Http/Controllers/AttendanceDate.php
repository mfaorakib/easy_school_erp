<?php

namespace Modules\Attendance\Http\Controllers;

use Illuminate\Http\Request;

/**
 * The date a sheet is opened for / saved against.
 *
 * Attendance is a record of a day that has happened: never in the future, and not
 * more than a year back (a typo like 2020 is far more likely than a real back-fill).
 */
final class AttendanceDate
{
    /** The earliest date a sheet can be saved for. */
    public static function earliest(): string
    {
        return now()->subYear()->toDateString();
    }

    /** A malformed or out-of-range ?date= (hand-edited in the URL) falls back to today / the nearest valid day. */
    public static function resolve(Request $request): string
    {
        $raw = $request->query('date');

        if (! is_string($raw) || ! ($parsed = \DateTime::createFromFormat('Y-m-d', $raw)) || $parsed->format('Y-m-d') !== $raw) {
            return now()->toDateString();
        }

        return min(max($raw, self::earliest()), now()->toDateString());
    }
}
