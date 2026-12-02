<?php

namespace Modules\GuardianPortal\Support;

use Carbon\CarbonInterface;
use Modules\Settings\Services\SettingsService;

/**
 * Small presentation helpers shared by the portal views and components, so a
 * page never hand-rolls its own money / date / status formatting.
 */
class PortalFormat
{
    private static ?string $symbol = null;

    /** 1,400.00 — prefixed with the school's currency symbol when one is configured. */
    public static function money(float|int|string|null $amount): string
    {
        if (self::$symbol === null) {
            self::$symbol = (string) (app(SettingsService::class)->get('currency_symbol') ?: '');
        }

        $number = number_format((float) $amount, 2);

        return self::$symbol !== '' ? self::$symbol.' '.$number : $number;
    }

    /** Localised date: "Mon, 30 Nov 2026" (month and weekday names follow the UI language). */
    public static function date(?CarbonInterface $date, string $format = 'd M Y'): string
    {
        return $date ? $date->copy()->locale(app()->getLocale())->translatedFormat($format) : '—';
    }

    /** Localised weekday from a stored day name ("sunday" → "Sun" / "রবি"). */
    public static function weekday(string $day, string $format = 'D'): string
    {
        try {
            return \Illuminate\Support\Carbon::parse($day)->locale(app()->getLocale())->translatedFormat($format);
        } catch (\Throwable) {
            return ucfirst($day);
        }
    }

    /** Badge tone for an attendance status code (P/L/A/F/H). */
    public static function attendanceTone(?string $code): string
    {
        return match ($code) {
            'P' => 'success',
            'L', 'F' => 'warning',
            'A' => 'danger',
            default => 'neutral',
        };
    }

    /** Localised label for an attendance status code. */
    public static function attendanceLabel(?string $code): string
    {
        return match ($code) {
            'P' => __('ui.present'),
            'L' => __('ui.late'),
            'A' => __('ui.absent'),
            'F' => __('ui.half_day'),
            'H' => __('ui.holiday'),
            default => '—',
        };
    }

    /** Badge tone for a fee balance status (paid / partial / due). */
    public static function feeTone(string $status): string
    {
        return match ($status) {
            'paid' => 'success',
            'partial' => 'warning',
            default => 'danger',
        };
    }

    public static function feeLabel(string $status): string
    {
        return match ($status) {
            'paid' => __('ui.paid'),
            'partial' => __('ui.partial'),
            default => __('ui.due'),
        };
    }

    /** Badge tone + label for a leave request status. */
    public static function leaveTone(string $status): string
    {
        return match ($status) {
            'approved' => 'success',
            'rejected' => 'danger',
            default => 'warning',
        };
    }

    public static function leaveLabel(string $status): string
    {
        return match ($status) {
            'approved' => __('ui.approved'),
            'rejected' => __('ui.rejected'),
            default => __('ui.pending'),
        };
    }

    /** Up to two initials for an avatar ("Arif Hossain" → "AH", "আরিফ হোসেন" → "আহ"). */
    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $second = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$second);
    }
}
