<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use App\Models\User;

/**
 * The tabs of the student profile, who may open each, and which module's tables it needs.
 *
 *  - `can`    permission the viewer must hold (null = anyone who may open the profile)
 *  - `tables` tables that must exist (a module that is not installed hides its tab)
 *  - `year`   the tab is scoped to the academic year picked in the switcher
 *  - `all`    ...and it also offers an "All years" choice
 */
final class ProfileTabs
{
    public const DEFAULT = 'overview';

    public const TABS = [
        'overview' => ['icon' => 'fa-id-card', 'can' => null, 'tables' => [], 'year' => true, 'all' => false],
        'attendance' => ['icon' => 'fa-calendar-check', 'can' => 'attendance.student.view', 'tables' => ['student_attendances'], 'year' => true, 'all' => true],
        'fees' => ['icon' => 'fa-money-bill-wave', 'can' => 'fees.view', 'tables' => ['fee_assignments', 'fee_masters', 'fee_payments'], 'year' => true, 'all' => true],
        'routine' => ['icon' => 'fa-table-cells', 'can' => 'timetable.view', 'tables' => ['timetable_entries', 'class_periods'], 'year' => true, 'all' => false],
        'exams' => ['icon' => 'fa-file-signature', 'can' => 'examination.results.view', 'tables' => ['exam_results', 'exams'], 'year' => true, 'all' => true],
        'homework' => ['icon' => 'fa-book-open', 'can' => 'homework.view', 'tables' => ['homeworks', 'homework_students'], 'year' => true, 'all' => true],
        'behaviour' => ['icon' => 'fa-scale-balanced', 'can' => 'behaviour.view', 'tables' => ['behaviour_records'], 'year' => true, 'all' => true],
        'library' => ['icon' => 'fa-book', 'can' => 'library.view', 'tables' => ['library_members', 'book_issues'], 'year' => false, 'all' => false],
        'transport' => ['icon' => 'fa-bus', 'can' => 'transport.view', 'tables' => ['student_transports'], 'year' => true, 'all' => true],
        'dormitory' => ['icon' => 'fa-bed', 'can' => 'dormitory.view', 'tables' => ['student_dormitories'], 'year' => true, 'all' => true],
        'wallet' => ['icon' => 'fa-wallet', 'can' => 'wallet.view', 'tables' => ['wallets', 'wallet_transactions'], 'year' => false, 'all' => false],
        'leave' => ['icon' => 'fa-plane-departure', 'can' => 'leave.view', 'tables' => ['student_leave_applications'], 'year' => true, 'all' => true],
        'documents' => ['icon' => 'fa-folder-open', 'can' => null, 'tables' => ['student_documents'], 'year' => false, 'all' => false],
        'history' => ['icon' => 'fa-clock-rotate-left', 'can' => null, 'tables' => ['student_records'], 'year' => false, 'all' => false],
    ];

    /**
     * Extension tabs: a tab whose whole body is one self-contained partial,
     * `academiccore::students.profile.partials.<key>`, that another feature ships on its own
     * (student care: health / contacts / meetings / activities; family, risk, timeline).
     * Nothing here needs to change when a partial is added or removed: a tab is listed only
     * while its view exists (view()->exists), so a missing partial simply is not a tab, and an
     * unknown ?tab= still falls back to the overview. The partial receives $student and $ctx and
     * is responsible for its own permission check (it renders nothing when the viewer may not).
     */
    public const EXTENSIONS = [
        'health' => ['icon' => 'fa-heart-pulse'],
        'contacts' => ['icon' => 'fa-address-book'],
        'meetings' => ['icon' => 'fa-people-arrows'],
        'activities' => ['icon' => 'fa-trophy'],
        'family' => ['icon' => 'fa-people-roof'],
        'risk' => ['icon' => 'fa-triangle-exclamation'],
        'timeline' => ['icon' => 'fa-timeline'],
    ];

    public const EXTENSION_VIEW = 'academiccore::students.profile.partials.';

    /** Is this a tab key the profile knows about (core or extension)? */
    public static function known(string $key): bool
    {
        return isset(self::TABS[$key]) || isset(self::EXTENSIONS[$key]);
    }

    public static function isExtension(string $key): bool
    {
        return isset(self::EXTENSIONS[$key]);
    }

    /** icon / permission / year behaviour of a tab, core or extension. */
    public static function meta(string $key): array
    {
        return self::TABS[$key]
            ?? (isset(self::EXTENSIONS[$key]) ? self::EXTENSIONS[$key] + ['can' => null, 'tables' => [], 'year' => false, 'all' => false] : []);
    }

    /** Tabs that are available at all (module installed / partial present), in display order; permission ignored. */
    public static function installed(): array
    {
        $core = array_keys(array_filter(self::TABS, fn ($t) => TableGuard::has(...$t['tables'])));
        $extensions = array_keys(array_filter(self::EXTENSIONS, fn ($e, $key) => view()->exists(self::EXTENSION_VIEW.$key), ARRAY_FILTER_USE_BOTH));

        return array_merge($core, $extensions);
    }

    /** Tabs this viewer may open, in display order. */
    public static function visibleTo(?User $user): array
    {
        return array_values(array_filter(
            self::installed(),
            fn ($key) => self::allowed($user, $key),
        ));
    }

    public static function allowed(?User $user, string $key): bool
    {
        $can = self::meta($key)['can'] ?? null;

        return $can === null || ($user !== null && $user->can($can));
    }

    public static function usesYear(string $key): bool
    {
        return (bool) (self::meta($key)['year'] ?? false);
    }

    public static function supportsAll(string $key): bool
    {
        return (bool) (self::meta($key)['all'] ?? false);
    }
}
