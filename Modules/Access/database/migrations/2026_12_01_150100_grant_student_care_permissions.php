<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-off, additive grants for databases that were seeded before student care existed.
 *
 * Student care (health records, emergency contacts and pickup, parent meetings and counselling notes,
 * clubs and awards) brings six permissions:
 *   studentcare.view / create / edit / delete, studentcare.confidential (counselling notes marked
 *   confidential) and studentcare.health (additionally needed to change health data, contacts, pickups).
 *
 * The seeder only ever seeds a role that has no permissions yet, so a school that already tuned its roles
 * would never receive them. This hands the super admin and the admin all six, and the teacher what a class
 * teacher needs - to read the care file and keep meeting notes and activities, but not to edit a child's
 * medical record or read confidential notes. Nobody else gains anything.
 *
 * Runs once (migrations are recorded), only ADDS and never removes, so a school that later takes one away
 * is not overridden again; running it a second time changes nothing. On a fresh database the roles do not
 * exist yet, so it is a no-op and the seeder's own defaults apply.
 */
return new class extends Migration
{
    private const ALL = [
        'studentcare.view', 'studentcare.create', 'studentcare.edit',
        'studentcare.delete', 'studentcare.confidential', 'studentcare.health',
    ];

    /** role => permissions to add */
    private array $grants = [
        'super-admin' => self::ALL,
        'admin' => self::ALL,
        'teacher' => ['studentcare.view', 'studentcare.create', 'studentcare.edit'],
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
