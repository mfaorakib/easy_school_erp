<?php

namespace Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Enums\Role as RoleEnum;
use Modules\Access\Services\RoleManagementService;
use Modules\Access\Support\AccessGuard;
use Modules\Access\Support\PermissionRegistry;
use Spatie\Permission\Models\Role;

/**
 * Edit which permissions a role carries.
 *
 * Whoever edits can only hand out permissions they hold themselves, and only a super admin may edit
 * the super-admin role (see RoleManagementService::updatePermissions) — otherwise a role editor
 * could give their own role everything (QA PE-1).
 */
class RolePermissionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:roles.edit'),
        ];
    }

    public function __construct(private readonly RoleManagementService $roles) {}

    public function edit(Request $request, Role $role)
    {
        $actor = $request->user();
        abort_if($role->name === RoleEnum::SuperAdmin->value && ! $actor->isSuperAdmin(), 403, __('a11.super_admin_only'));

        $role->load('permissions');
        $current = $role->permissions->pluck('name')->all();

        // Someone who is not a super admin is only offered the permissions they hold themselves.
        $mine = $actor->isSuperAdmin() ? null : array_flip(AccessGuard::permissionNames($actor));

        $groups = collect(PermissionRegistry::all())
            ->map(fn ($perms) => collect($perms)
                ->filter(fn ($d, $key) => $mine === null || isset($mine[$key]))
                ->mapWithKeys(fn ($d, $key) => [$key => $key.' — '.$d])
                ->all())
            ->filter();

        return view('access::roles.edit', [
            'role' => $role,
            'groups' => $groups,
            'current' => $current,
            'isSystem' => $this->roles->isSystemRole($role),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:100'],
        ]);

        $this->roles->updatePermissions($role, $data['permissions'] ?? [], $request->user());

        return redirect()->route('access.roles.edit', $role)->with('status', __('a11.permissions_updated'));
    }
}
