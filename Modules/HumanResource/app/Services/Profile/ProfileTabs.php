<?php

namespace Modules\HumanResource\Services\Profile;

use App\Models\User;

/**
 * The tabs of the staff profile, who may open each, and which module's tables it needs.
 *
 *  - `can`      permission(s) the viewer must hold (null = anyone who may open the profile; a list = ANY of them)
 *  - `tables`   tables that must exist (a module that is not installed hides its tab)
 *  - `teaching` only for teaching staff (a clerk or a driver never sees it)
 *  - `year`     the tab is scoped to the academic year picked in the switcher
 *  - `all`      ...and it also offers an "All years" choice
 */
final class ProfileTabs
{
    public const DEFAULT = 'overview';

    public const TABS = [
        'overview' => ['icon' => 'fa-id-card', 'can' => null, 'tables' => [], 'teaching' => false, 'year' => false, 'all' => false],
        'classes' => ['icon' => 'fa-chalkboard-user', 'can' => ['timetable.view', 'academic.view'], 'tables' => ['subject_assignments'], 'teaching' => true, 'year' => true, 'all' => false],
        'teaching' => ['icon' => 'fa-clipboard-list', 'can' => ['timetable.view', 'homework.view', 'lesson.view'], 'tables' => [], 'teaching' => true, 'year' => true, 'all' => true],
        'earnings' => ['icon' => 'fa-money-bill-wave', 'can' => 'payroll.view', 'tables' => ['payslips'], 'teaching' => false, 'year' => true, 'all' => true],
        'attendance' => ['icon' => 'fa-calendar-check', 'can' => 'attendance.staff.view', 'tables' => ['staff_attendances'], 'teaching' => false, 'year' => true, 'all' => true],
        'leave' => ['icon' => 'fa-plane-departure', 'can' => 'leave.view', 'tables' => ['leave_applications', 'leave_types'], 'teaching' => false, 'year' => true, 'all' => true],
        'evaluations' => ['icon' => 'fa-star-half-stroke', 'can' => 'leave.evaluation.manage', 'tables' => ['teacher_evaluations'], 'teaching' => false, 'year' => true, 'all' => true],
        'documents' => ['icon' => 'fa-folder-open', 'can' => 'documents.generate', 'tables' => ['document_generation_logs'], 'teaching' => false, 'year' => false, 'all' => false],
        'history' => ['icon' => 'fa-clock-rotate-left', 'can' => null, 'tables' => [], 'teaching' => false, 'year' => false, 'all' => false],
    ];

    /** The sections of the teaching log and what each needs. */
    public const TEACHING_SECTIONS = [
        'proxy' => ['can' => 'timetable.view', 'tables' => ['proxy_classes']],
        'notebooks' => ['can' => 'homework.view', 'tables' => ['notebook_checks']],
        'homework' => ['can' => 'homework.view', 'tables' => ['homeworks']],
        'lessons' => ['can' => 'lesson.view', 'tables' => ['lessons', 'lesson_topics']],
    ];

    /** Tabs whose module tables are installed (permission and staff kind ignored). */
    public static function installed(): array
    {
        return array_keys(array_filter(self::TABS, function ($tab, $key) {
            if ($key === 'teaching') {
                return count(self::teachingSections(null)) > 0;
            }

            return Tables::has(...$tab['tables']);
        }, ARRAY_FILTER_USE_BOTH));
    }

    /** Tabs this viewer may open for this kind of staff member, in display order. */
    public static function visibleTo(?User $user, bool $teaching): array
    {
        return array_values(array_filter(
            self::installed(),
            fn ($key) => self::allowed($user, $key) && ($teaching || ! self::TABS[$key]['teaching']),
        ));
    }

    public static function allowed(?User $user, string $key): bool
    {
        $can = self::TABS[$key]['can'] ?? null;

        if ($can === null) {
            return true;
        }

        return $user !== null && $user->canAny((array) $can);
    }

    /**
     * Sections of the teaching log that exist and (when a user is given) that user may open.
     *
     * @return list<string>
     */
    public static function teachingSections(?User $user): array
    {
        return array_values(array_filter(array_keys(self::TEACHING_SECTIONS), function ($key) use ($user) {
            $section = self::TEACHING_SECTIONS[$key];

            return Tables::has(...$section['tables']) && ($user === null || $user->can($section['can']));
        }));
    }

    public static function usesYear(string $key): bool
    {
        return (bool) (self::TABS[$key]['year'] ?? false);
    }

    public static function supportsAll(string $key): bool
    {
        return (bool) (self::TABS[$key]['all'] ?? false);
    }
}
