<?php

namespace Modules\Access\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Access\Enums\Role;

class AdminUserSeeder extends Seeder
{
    /**
     * Guarantees a super-admin login always exists, without ever clobbering
     * an already-created admin's password: this runs on every container
     * boot (see docker/entrypoint.sh), and a plain updateOrCreate() with a
     * hardcoded password would silently reset a school's own changed
     * password back to the default on every restart/redeploy.
     */
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => 'admin@easyschool.test']);

        $isNew = ! $admin->exists;

        $admin->fill([
            'name'      => $admin->name ?: 'Super Admin',
            'username'  => $admin->username ?: 'admin',
            'is_active' => true,
        ]);

        if ($isNew) {
            $admin->password = Hash::make(env('ADMIN_DEFAULT_PASSWORD', 'password'));
        }

        $admin->save();

        $admin->syncRoles([Role::SuperAdmin->value]);
    }
}
