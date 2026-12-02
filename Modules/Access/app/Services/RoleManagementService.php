<?php

namespace Modules\Access\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Enums\Role as RoleEnum;
use Modules\Access\Support\AccessGuard;
use Modules\Access\Support\ActivityLogger;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Role/permission administration. The 9 fixed system roles (see Role enum)
 * can be RE-PERMISSIONED freely but never renamed or deleted — business
 * logic elsewhere depends on their exact slugs existing (e.g. the Guardian
 * Portal's `role:parent` gate, Staff::scopeTeachers()).
 */
class RoleManagementService
{
    public function createRole(string $name): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);

        ActivityLogger::log('role.created', "Created role \"{$name}\".", $role);

        return $role;
    }

    /**
     * Replace a role's permissions. A non-super-admin may only add permissions they hold
     * themselves (asking for any other is refused), permissions on the role that they do not
     * hold are left as they are, and the super-admin role cannot be edited by them at all
     * (QA PE-1: a role editor could otherwise give their own role everything).
     *
     * @param  string[]  $permissionNames
     */
    public function updatePermissions(Role $role, array $permissionNames, ?User $actor = null): void
    {
        $before = $role->permissions()->pluck('name')->all();
        $after = Permission::whereIn('name', $permissionNames)->pluck('name')->all();

        if ($actor && ! $actor->isSuperAdmin()) {
            abort_if($role->name === RoleEnum::SuperAdmin->value, 403, __('a11.super_admin_only'));

            $mine = $actor->getAllPermissions()->pluck('name')->all();
            abort_if(array_diff($after, $before, $mine) !== [], 403, __('a11.cannot_grant_higher'));

            $after = array_values(array_unique(array_merge($after, array_diff($before, $mine))));
        }

        $role->syncPermissions($after);

        ActivityLogger::log(
            'role.permissions_updated',
            "Updated permissions for role \"{$role->name}\".",
            $role,
            ['before' => $before, 'after' => $after]
        );
    }

    /**
     * Roles are deleted for good (the Spatie role table has no soft delete, and a "trashed" role
     * that still granted its permissions would be worse than none), so deleting is guarded instead:
     * a built-in role never goes, and a role somebody still holds cannot be removed from under them.
     *
     * @throws ValidationException
     */
    public function deleteRole(Role $role): void
    {
        if ($this->isSystemRole($role)) {
            throw ValidationException::withMessages(['role' => __('a11.role_is_system')]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => __('a11.role_in_use', ['name' => $role->name])]);
        }

        $name = $role->name;
        $role->delete();

        ActivityLogger::log('role.deleted', "Deleted role \"{$name}\".", $role);
    }

    public function isSystemRole(Role $role): bool
    {
        return in_array($role->name, array_map(fn ($r) => $r->value, RoleEnum::cases()), true);
    }

    /**
     * Give a user exactly these roles — as far as $actor is allowed to.
     *
     * Only roles the actor may grant or take away are changed; any role the actor could not have
     * granted (a higher one) is left exactly as it is, and asking for a new one is refused. This is
     * the single choke point behind every "assign role" path (QA PE-1).
     *
     * @param  string[]  $roleNames
     */
    public function assignRoles(User $user, array $roleNames, ?User $actor = null): void
    {
        $actor ??= auth()->user();
        $before = $user->roles()->pluck('name')->all();
        $requested = Role::with('permissions')->whereIn('name', $roleNames)->get();

        // Of the roles being asked for, any that the user does not hold yet and the actor may not give out?
        $forbidden = $requested->reject(fn (Role $r) => in_array($r->name, $before, true))
            ->reject(fn (Role $r) => $actor && AccessGuard::canAssignRole($actor, $r));
        if ($forbidden->isNotEmpty()) {
            abort(403, __('a11.cannot_assign_role', ['role' => $forbidden->pluck('name')->implode(', ')]));
        }

        // Roles the user already holds that the actor may not touch stay exactly as they are.
        $kept = Role::with('permissions')->whereIn('name', $before)->get()
            ->reject(fn (Role $r) => $actor && AccessGuard::canAssignRole($actor, $r));

        $user->syncRoles($requested->merge($kept)->unique('id'));
        $after = $user->roles()->pluck('name')->all();

        ActivityLogger::log(
            'user.roles_updated',
            "Updated roles for user \"{$user->name}\": ".(empty($after) ? 'none' : implode(', ', $after)).'.',
            $user,
            ['before' => $before, 'after' => $after]
        );
    }
}
