<?php

namespace Modules\AcademicCore\Support;

use App\Models\User;

/**
 * Who may do what with a student's care data (health, contacts, meetings, activities).
 *
 *   studentcare.view          read everything that is not confidential
 *   studentcare.create / edit / delete   write it (delete covers restore + delete forever)
 *   studentcare.confidential  read, write and export confidential counselling notes
 *   studentcare.health        ADDITIONALLY required to write the safety records: the health profile,
 *                             vaccinations, measurements, nurse visits, emergency contacts and pickups.
 *                             A class teacher may keep meeting notes and activities without being able
 *                             to edit a child's medical record.
 *
 * Controllers (route middleware) and views both ask here so a button is never shown for an action
 * the route would refuse.
 */
final class CareAccess
{
    /** The record types that need studentcare.health on top of the action permission. */
    public const SAFETY = ['health', 'vaccinations', 'measurements', 'visits', 'contacts', 'pickups'];

    /** Every record type with a list page, keyed by the route segment. */
    public const KINDS = ['visits', 'meetings', 'activities', 'contacts', 'vaccinations', 'measurements', 'pickups'];

    public static function view(?User $user = null): bool
    {
        return self::has('studentcare.view', $user);
    }

    public static function confidential(?User $user = null): bool
    {
        return self::has('studentcare.confidential', $user);
    }

    /**
     * @param  string  $action  create | edit | delete
     * @param  string  $kind  one of KINDS, or "health" for the health profile
     */
    public static function can(string $action, string $kind, ?User $user = null): bool
    {
        if (! self::has('studentcare.'.$action, $user)) {
            return false;
        }

        return ! in_array($kind, self::SAFETY, true) || self::has('studentcare.health', $user);
    }

    private static function has(string $permission, ?User $user): bool
    {
        $user ??= auth()->user();

        return (bool) $user?->can($permission);
    }
}
