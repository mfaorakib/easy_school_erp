<?php

namespace Modules\Access\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Access\Enums\Role as RoleEnum;
use Spatie\Permission\Models\Role;

/**
 * Who may touch whom: the rules that stop a user-manager from climbing above their own level
 * (QA PE-1: an `admin` could hand anyone, themselves included, the `super-admin` role, and open a
 * super-admin's edit form to take the account over).
 *
 *  - The `super-admin` role can only be granted or revoked by a super admin, and a super-admin
 *    account can only be edited, reset, deactivated or deleted by a super admin.
 *  - Nobody can grant a role that carries a permission they do not hold themselves
 *    ("a role higher than their own"), nor strip such a role from somebody.
 *  - (UserController adds: nobody changes their own roles or deactivates/deletes themselves, so the
 *    last super admin cannot lock the school out.)
 *
 * Every endpoint that changes a user's roles, a user account, or a role's permissions goes
 * through here, so the rule lives in one place instead of in each controller.
 */
final class AccessGuard
{
    public static function isSuperAdmin(?User $user): bool
    {
        return (bool) $user?->isSuperAdmin();
    }

    /** May $actor open or change the account $target? (Only a super admin may touch a super admin.) */
    public static function canManageUser(User $actor, User $target): bool
    {
        return ! $target->isSuperAdmin() || $actor->isSuperAdmin();
    }

    /** May $actor grant (or take away) this role? */
    public static function canAssignRole(User $actor, Role $role): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($role->name === RoleEnum::SuperAdmin->value) {
            return false;
        }

        // A role is "higher" if it carries any permission the actor does not hold.
        return $role->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }

    /** @return Collection<int,Role> the roles $actor may hand out, for the role checkboxes. */
    public static function assignableRoles(User $actor): Collection
    {
        return Role::with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $r) => self::canAssignRole($actor, $r))
            ->values();
    }

    /** @return string[] every permission $actor holds (what they are allowed to hand on). */
    public static function permissionNames(User $actor): array
    {
        return $actor->getAllPermissions()->pluck('name')->all();
    }
}
