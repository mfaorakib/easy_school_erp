<?php

namespace Modules\Access\Services;

use App\Models\User;
use Modules\Access\Enums\Role as RoleEnum;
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

    /** @param  string[]  $permissionNames */
    public function updatePermissions(Role $role, array $permissionNames): void
    {
        $before = $role->permissions()->pluck('name')->all();

        $role->syncPermissions(Permission::whereIn('name', $permissionNames)->get());

        ActivityLogger::log(
            'role.permissions_updated',
            "Updated permissions for role \"{$role->name}\".",
            $role,
            ['before' => $before, 'after' => $permissionNames]
        );
    }

    public function deleteRole(Role $role): void
    {
        abort_if($this->isSystemRole($role), 422, 'This role is built into the system and cannot be deleted.');

        $name = $role->name;
        $role->delete();

        ActivityLogger::log('role.deleted', "Deleted role \"{$name}\".", $role);
    }

    public function isSystemRole(Role $role): bool
    {
        return in_array($role->name, array_map(fn ($r) => $r->value, RoleEnum::cases()), true);
    }

    /** @param  string[]  $roleNames */
    public function assignRoles(User $user, array $roleNames): void
    {
        $before = $user->roles()->pluck('name')->all();

        $user->syncRoles(Role::whereIn('name', $roleNames)->get());

        ActivityLogger::log(
            'user.roles_updated',
            "Updated roles for user \"{$user->name}\": ".(empty($roleNames) ? 'none' : implode(', ', $roleNames)).'.',
            $user,
            ['before' => $before, 'after' => $roleNames]
        );
    }
}
