<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-off, additive grants for databases that were seeded before this release.
 *
 * The seeder only ever seeds a role that has no permissions yet (so a deploy can
 * never wipe a school's own tuning), which means a database that already exists
 * would never receive:
 *   - the new user-management permissions (users.create/edit/delete/reset_password),
 *   - the defaults QA found missing: teacher -> timetable.view + examination.view (G-1),
 *     receptionist -> students.view (G-3).
 *
 * This runs exactly once (migrations are recorded), only ADDS permissions and never
 * removes any, so a school that later takes one away is not overridden again.
 * On a fresh database the roles do not exist yet, so it is a no-op and the seeder's
 * own defaults apply.
 */
return new class extends Migration
{
    /** role => permissions to add */
    private array $grants = [
        'super-admin' => ['users.create', 'users.edit', 'users.delete', 'users.reset_password'],
        'admin' => ['users.create', 'users.edit', 'users.delete', 'users.reset_password'],
        'teacher' => ['timetable.view', 'examination.view'],
        'receptionist' => ['students.view'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->grants as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($permissions as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            $role->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive data migration: nothing to undo (permissions may since have been tuned by hand).
    }
};
