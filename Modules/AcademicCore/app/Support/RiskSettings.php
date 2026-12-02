<?php

namespace Modules\AcademicCore\Support;

use Modules\Foundation\Services\SettingService;

/**
 * The thresholds behind the early-warning ("at risk") flags, kept in the shared settings store
 * (Foundation `settings` table, group "risk", keys "risk.<name>") so a school can tune them
 * from Academic > At-risk students > Settings without a deploy.
 *
 * Every key has a default, so a school that never opens the screen still gets sensible flags.
 * A "warning" threshold raises a warning flag; the matching *_critical key escalates it.
 *
 * Comparison rules (also printed on the settings screen):
 *   attendance        below X %  (exactly X % is fine)          over the last N school days
 *   absent streak     N or more consecutive school days absent
 *   late arrivals     N or more "late" marks in that same window
 *   fee due           ABOVE Y (exactly Y is fine)               overdue MORE than Z days
 *   failed subjects   K or more failed subjects in the latest exam
 *   behaviour         total points BELOW -P over the last D days
 */
final class RiskSettings
{
    public const GROUP = 'risk';

    /** name => default. Integers stay integers, everything else is a decimal. */
    public const DEFAULTS = [
        'attendance_below' => 75,
        'attendance_critical_below' => 50,
        'attendance_days' => 30,
        'attendance_min_days' => 5,
        'absent_streak' => 3,
        'absent_streak_critical' => 7,
        'late_count' => 5,
        'fee_due_above' => 5000,
        'fee_due_critical_above' => 20000,
        'fee_overdue_days' => 30,
        'fee_overdue_critical_days' => 90,
        'failed_subjects' => 2,
        'failed_subjects_critical' => 4,
        'behaviour_points' => 5,
        'behaviour_critical_points' => 15,
        'behaviour_days' => 90,
    ];

    /** Keys that hold whole numbers (days, counts). */
    public const INTEGERS = [
        'attendance_days', 'attendance_min_days', 'absent_streak', 'absent_streak_critical', 'late_count',
        'fee_overdue_days', 'fee_overdue_critical_days', 'failed_subjects', 'failed_subjects_critical', 'behaviour_days',
    ];

    public function __construct(private readonly SettingService $settings) {}

    /** @return array<string,int|float> every threshold, the school's own value or the default */
    public function all(): array
    {
        $values = [];

        foreach (self::DEFAULTS as $name => $default) {
            $raw = $this->settings->get(self::GROUP.'.'.$name);
            $values[$name] = self::cast($name, is_numeric($raw) ? $raw : $default);
        }

        return $values;
    }

    /** @param array<string,mixed> $values only the known keys are stored */
    public function save(array $values): void
    {
        foreach (self::DEFAULTS as $name => $default) {
            if (array_key_exists($name, $values) && is_numeric($values[$name])) {
                $this->settings->set(self::GROUP.'.'.$name, (string) self::cast($name, $values[$name]), 'string', self::GROUP);
            }
        }
    }

    public function reset(): void
    {
        $this->save(self::DEFAULTS);
    }

    /** Validation rules for the settings form (the critical value may never be the milder one). */
    public static function rules(): array
    {
        return [
            'attendance_below' => ['required', 'numeric', 'min:1', 'max:100'],
            'attendance_critical_below' => ['required', 'numeric', 'min:0', 'max:100', 'lte:attendance_below'],
            'attendance_days' => ['required', 'integer', 'min:5', 'max:200'],
            'attendance_min_days' => ['required', 'integer', 'min:1', 'max:100', 'lte:attendance_days'],
            'absent_streak' => ['required', 'integer', 'min:2', 'max:60'],
            'absent_streak_critical' => ['required', 'integer', 'min:2', 'max:60', 'gte:absent_streak'],
            'late_count' => ['required', 'integer', 'min:2', 'max:60'],
            'fee_due_above' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'fee_due_critical_above' => ['required', 'numeric', 'min:0', 'max:9999999', 'gte:fee_due_above'],
            'fee_overdue_days' => ['required', 'integer', 'min:1', 'max:730'],
            'fee_overdue_critical_days' => ['required', 'integer', 'min:1', 'max:730', 'gte:fee_overdue_days'],
            'failed_subjects' => ['required', 'integer', 'min:1', 'max:30'],
            'failed_subjects_critical' => ['required', 'integer', 'min:1', 'max:30', 'gte:failed_subjects'],
            'behaviour_points' => ['required', 'numeric', 'min:0.5', 'max:9999'],
            'behaviour_critical_points' => ['required', 'numeric', 'min:0.5', 'max:9999', 'gte:behaviour_points'],
            'behaviour_days' => ['required', 'integer', 'min:7', 'max:730'],
        ];
    }

    private static function cast(string $name, mixed $value): int|float
    {
        return in_array($name, self::INTEGERS, true) ? (int) round((float) $value) : (float) $value;
    }
}
