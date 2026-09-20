<?php

namespace App\Support;

/**
 * Formatting for exam sitting times.
 *
 * The schedule, the routine print-out, the marks screen and the admit card all
 * show the same sitting, so the formatting lives here rather than being
 * re-implemented per view -- otherwise one screen says "10:00 - 13:00" and the
 * next says "10:00am" for the same row.
 */
class ExamTime
{
    /**
     * "10:00 AM" for a TIME column, or an em dash when it is unset.
     *
     * The column is a plain TIME, so it is formatted directly rather than being
     * pushed through a date cast that would attach today's date to it.
     */
    public static function time($value, string $empty = '—'): string
    {
        if (! $value) {
            return $empty;
        }

        $ts = strtotime((string) $value);

        return $ts === false ? $empty : date('h:i A', $ts);
    }

    /** "10:00 AM – 1:00 PM", or the em dash when either end is missing. */
    public static function range($start, $end, string $empty = '—'): string
    {
        if (! $start || ! $end) {
            return $empty;
        }

        return self::time($start).' – '.self::time($end);
    }

    /**
     * "3h", "45m" or "2h 30m" from a minute count.
     *
     * Localised through ui.hours_short / ui.minutes_short so a Bengali routine
     * reads "৩ঘ ৩০মি" rather than falling back to English letters.
     */
    public static function duration(?int $minutes, string $empty = '—'): string
    {
        if ($minutes === null || $minutes <= 0) {
            return $empty;
        }

        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        $parts = [];
        if ($h > 0) {
            $parts[] = $h.__('ui.hours_short');
        }
        if ($m > 0 || $h === 0) {
            $parts[] = $m.__('ui.minutes_short');
        }

        return implode(' ', $parts);
    }
}
