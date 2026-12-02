<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-off, additive grants for databases that were seeded before these permissions existed.
 *
 * Three actions had no permission of their own and borrowed another one:
 *   - voiding / restoring / deleting a fee payment rode on `fees.masters.delete` (the fee-structure delete);
 *   - deleting, restoring and force-deleting payroll templates, salary assignments, payslips and
 *     salary advances rode on `payroll.edit`;
 *   - editing, deleting, restoring and force-deleting a wallet or a wallet transaction rode on `wallet.manage`
 *     (which stays the permission for posting a deposit / withdrawal).
 *
 * They are now `fees.void`, `payroll.delete`, `wallet.edit` and `wallet.delete`. So that nobody loses what
 * they could do yesterday, every role (and any user holding it directly) that has the permission the action
 * used to ride on receives the new one. On top of that the super admin gets all of them, and the accountant
 * gets `fees.void` - it is the accountant's job to void a receipt, and the role could not before.
 *
 * Runs exactly once (migrations are recorded), only ADDS and never removes anything, so a school that later
 * takes one away is not overridden again. On a fresh database no role or old permission exists yet, so it is
 * a no-op and the seeder's own defaults apply.
 */
return new class extends Migration
{
    /** the permission an action used to ride on => the permissions that action now needs */
    private array $inherit = [
        'fees.masters.delete' => ['fees.void'],
        'payroll.edit' => ['payroll.delete'],
        'wallet.manage' => ['wallet.edit', 'wallet.delete'],
    ];

    /** role => permissions to add whatever it holds today */
    private array $grants = [
        'super-admin' => ['fees.void', 'payroll.delete', 'wallet.edit', 'wallet.delete'],
        'accountant' => ['fees.void'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        // Whoever could do it before can still do it.
        foreach ($this->inherit as $oldName => $newNames) {
            $old = Permission::where('name', $oldName)->where('guard_name', 'web')->first();
            if (! $old) {
                continue;
            }

            foreach ($newNames as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            foreach ($old->roles()->get() as $role) {
                $role->givePermissionTo($newNames);
            }

            // Permissions can also be given to one user directly.
            if (Schema::hasTable('model_has_permissions') && Schema::hasTable('users')) {
                foreach ($old->users()->get() as $user) {
                    $user->givePermissionTo($newNames);
                }
            }
        }

        // The roles that should have them as a default, wherever the role exists.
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
