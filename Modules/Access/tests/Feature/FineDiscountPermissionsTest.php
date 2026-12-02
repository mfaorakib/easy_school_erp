<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Support\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * `fees.fines.manage` and `fees.discounts.apply`: imposing / adjusting / waiving a student fine used to ride on
 * `fees.collect`, and reducing a student's fee on `fees.discounts.attach` (now replaced by `apply`). The registry
 * and the seeder define them; the data migration hands them to whoever could do the action before, so no school
 * loses access on upgrade and nobody gains anything they could not do yesterday.
 */
class FineDiscountPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = ['fees.fines.manage', 'fees.discounts.apply'];

    private const MIGRATION = 'Modules/Access/database/migrations/2026_12_01_170100_grant_fine_and_discount_permissions.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function role(string $name): Role
    {
        return Role::findByName($name);
    }

    private function runMigration(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $migration = require base_path(self::MIGRATION);
        $migration->up();
    }

    /** Make the database look like one seeded before this release: the new permissions are simply not there, the old one is. */
    private function asBeforeTheRelease(): void
    {
        Permission::whereIn('name', self::NEW)->get()->each->delete();
        Permission::firstOrCreate(['name' => 'fees.discounts.attach', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function holds(Role $role, string $permission): bool
    {
        return $role->fresh()->permissions->contains('name', $permission);
    }

    public function test_the_registry_lists_the_new_permissions_with_labels(): void
    {
        $all = collect(PermissionRegistry::all())->collapse();

        foreach (self::NEW as $key) {
            $this->assertArrayHasKey($key, $all->all());
            $this->assertNotSame('', trim($all[$key]));
        }
        $this->assertSame(count(PermissionRegistry::keys()), count(array_unique(PermissionRegistry::keys())), 'no key is listed twice');
    }

    public function test_by_default_the_accountant_and_admins_hold_both_and_a_teacher_holds_neither(): void
    {
        foreach (['super-admin', 'admin', 'accountant'] as $name) {
            foreach (self::NEW as $key) {
                $this->assertTrue($this->holds($this->role($name), $key), "$name $key");
            }
        }

        foreach (['teacher', 'receptionist', 'librarian', 'driver', 'student', 'parent'] as $name) {
            foreach (self::NEW as $key) {
                $this->assertFalse($this->holds($this->role($name), $key), "$name must not hold $key");
            }
        }
        $this->assertFalse($this->holds($this->role('teacher'), 'fees.collect'));
    }

    public function test_a_school_can_give_a_teacher_just_these_in_the_role_matrix(): void
    {
        $teacher = $this->role('teacher');
        $teacher->givePermissionTo(['fees.view', ...self::NEW]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = $this->actingAsRole('teacher');
        $this->assertTrue($user->can('fees.fines.manage'));
        $this->assertTrue($user->can('fees.discounts.apply'));
        $this->assertFalse($user->can('fees.collect'), 'the right to take money is separate');
        $this->assertFalse($user->can('fees.void'));
    }

    public function test_the_migration_gives_the_new_permissions_to_whoever_held_the_one_the_action_used_to_ride_on(): void
    {
        // The old discount permission is no longer in the registry, but a database seeded before this release still has it.
        Permission::firstOrCreate(['name' => 'fees.discounts.attach', 'guard_name' => 'web']);
        $collector = Role::create(['name' => 'cashier', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.collect']);
        $discounter = Role::create(['name' => 'discount-clerk', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.discounts.attach']);
        $viewer = Role::create(['name' => 'viewer', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.masters.view', 'fees.masters.edit', 'fees.void']);
        // The school has already tuned the admin role: no collecting here.
        $this->role('admin')->revokePermissionTo('fees.collect');
        // One user holds fees.collect directly, another the old discount permission directly.
        $direct = User::create(['name' => 'Direct', 'username' => 'direct', 'password' => bcrypt('x'), 'is_active' => true]);
        $direct->givePermissionTo('fees.collect');
        $directDiscount = User::create(['name' => 'DirectD', 'username' => 'directd', 'password' => bcrypt('x'), 'is_active' => true]);
        $directDiscount->givePermissionTo('fees.discounts.attach');

        $this->asBeforeTheRelease();
        $this->runMigration();

        // fees.collect -> fees.fines.manage only (discounts rode on fees.discounts.attach, not on collect)
        $this->assertTrue($this->holds($collector, 'fees.fines.manage'));
        $this->assertFalse($this->holds($collector, 'fees.discounts.apply'));
        // fees.discounts.attach -> fees.discounts.apply only
        $this->assertTrue($this->holds($discounter, 'fees.discounts.apply'));
        $this->assertFalse($this->holds($discounter, 'fees.fines.manage'));
        // a role that could do neither before gains neither
        foreach (self::NEW as $key) {
            $this->assertFalse($this->holds($viewer, $key), "a role that could not do it before must not gain $key");
        }

        // direct grants follow too
        $this->assertTrue($direct->fresh()->hasDirectPermission('fees.fines.manage'));
        $this->assertFalse($direct->fresh()->hasDirectPermission('fees.discounts.apply'));
        $this->assertTrue($directDiscount->fresh()->hasDirectPermission('fees.discounts.apply'));
        $this->assertFalse($directDiscount->fresh()->hasDirectPermission('fees.fines.manage'));

        // the super admin always gets both; the accountant holds collect by default, so it gets fines.manage through inheritance
        foreach (self::NEW as $key) {
            $this->assertTrue($this->holds($this->role('super-admin'), $key), "super-admin $key");
        }
        $this->assertTrue($this->holds($this->role('accountant'), 'fees.fines.manage'));
        // the admin had been stripped of collect, so it does not gain fines.manage
        $this->assertFalse($this->holds($this->role('admin'), 'fees.fines.manage'));

        // nothing else moves
        $this->assertFalse($this->holds($this->role('teacher'), 'fees.fines.manage'));
        $this->assertFalse($this->holds($this->role('teacher'), 'fees.discounts.apply'));

        // the permission cache was refreshed: a real user sees it straight away
        $user = User::create(['name' => 'Lead', 'username' => 'lead', 'password' => bcrypt('x'), 'is_active' => true]);
        $user->assignRole('cashier');
        $this->assertTrue($user->can('fees.fines.manage'));
    }

    public function test_the_migration_only_adds_and_is_idempotent(): void
    {
        $collector = Role::create(['name' => 'cashier', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.collect']);
        $this->asBeforeTheRelease();

        $this->runMigration();
        $after = $collector->fresh()->permissions->pluck('name')->sort()->values()->all();
        $counts = [Permission::count(), \DB::table('role_has_permissions')->count()];

        $this->runMigration();

        $this->assertSame($after, $collector->fresh()->permissions->pluck('name')->sort()->values()->all());
        $this->assertSame($counts, [Permission::count(), \DB::table('role_has_permissions')->count()]);
        $this->assertSame(['fees.collect', 'fees.fines.manage', 'fees.view'], $after, 'the old permission is kept: it only adds');

        // A role the school has stripped down is left alone (the migration never removes, and grants nothing it was not asked to).
        $this->role('teacher')->syncPermissions(['students.view']);
        $this->runMigration();
        $this->assertSame(['students.view'], $this->role('teacher')->fresh()->permissions->pluck('name')->all());
    }

    public function test_on_a_fresh_database_the_migration_does_nothing(): void
    {
        // No roles, no permissions: what `migrate` sees before the seeder has ever run.
        \DB::table('role_has_permissions')->delete();
        \DB::table('model_has_roles')->delete();
        \DB::table('model_has_permissions')->delete();
        Role::query()->delete();
        Permission::query()->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->runMigration();

        $this->assertSame(0, Permission::count());
        $this->assertSame(0, Role::count());
    }
}
