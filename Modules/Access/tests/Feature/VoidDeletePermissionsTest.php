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
 * `fees.void`, `payroll.delete`, `wallet.edit` and `wallet.delete`: actions that used to
 * borrow another permission (`fees.masters.delete`, `payroll.edit`, `wallet.manage`) because
 * their own was never created. The registry and the seeder define them; the data migration
 * hands them to whoever could do the action before, so no school loses access on upgrade.
 */
class VoidDeletePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = ['fees.void', 'payroll.delete', 'wallet.edit', 'wallet.delete'];

    private const MIGRATION = 'Modules/Access/database/migrations/2026_12_01_120000_grant_void_delete_permissions.php';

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

    /** Make the database look like one seeded before this release: the new permissions are simply not there. */
    private function asBeforeTheRelease(): void
    {
        Permission::whereIn('name', self::NEW)->get()->each->delete();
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

    public function test_the_default_roles_get_what_they_should_and_nobody_else_gains_them(): void
    {
        foreach (self::NEW as $key) {
            $this->assertTrue($this->holds($this->role('super-admin'), $key), "super-admin $key");
            $this->assertTrue($this->holds($this->role('admin'), $key), "admin $key");
        }

        // The accountant voids receipts; it holds neither the payroll nor the wallet edit/delete siblings, so it does not gain them.
        $accountant = $this->role('accountant');
        $this->assertTrue($this->holds($accountant, 'fees.void'));
        foreach (['payroll.delete', 'wallet.edit', 'wallet.delete', 'fees.masters.delete'] as $key) {
            $this->assertFalse($this->holds($accountant, $key), "accountant must not hold $key");
        }

        foreach (['teacher', 'receptionist', 'librarian', 'driver', 'student', 'parent'] as $name) {
            foreach (self::NEW as $key) {
                $this->assertFalse($this->holds($this->role($name), $key), "$name must not hold $key");
            }
        }
    }

    public function test_an_accountant_account_really_is_allowed_to_void_and_a_teacher_is_not(): void
    {
        $this->assertTrue($this->actingAsRole('accountant')->can('fees.void'));
        $this->assertFalse($this->actingAsRole('teacher')->can('fees.void'));
    }

    public function test_the_migration_gives_the_new_permissions_to_whoever_held_the_one_the_action_used_to_ride_on(): void
    {
        // A custom role per old permission, and one that holds none of them.
        $structure = Role::create(['name' => 'fee-structure-admin', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.masters.delete']);
        $payrollEditor = Role::create(['name' => 'payroll-editor', 'guard_name' => 'web'])->givePermissionTo(['payroll.view', 'payroll.edit']);
        $walletManager = Role::create(['name' => 'wallet-manager', 'guard_name' => 'web'])->givePermissionTo(['wallet.view', 'wallet.manage']);
        $viewer = Role::create(['name' => 'viewer', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'payroll.view', 'wallet.view', 'fees.masters.edit', 'wallet.create', 'payroll.create']);
        // The school has already tuned the admin role: no payroll editing here.
        $this->role('admin')->revokePermissionTo('payroll.edit');
        // And one user holds the old fee permission directly, with no role at all.
        $direct = User::create(['name' => 'Direct', 'username' => 'direct', 'password' => bcrypt('x'), 'is_active' => true]);
        $direct->givePermissionTo('fees.masters.delete');

        $this->asBeforeTheRelease();
        $this->runMigration();

        $this->assertTrue($this->holds($structure, 'fees.void'));
        $this->assertFalse($this->holds($structure, 'payroll.delete'));
        $this->assertFalse($this->holds($structure, 'wallet.delete'));

        $this->assertTrue($this->holds($payrollEditor, 'payroll.delete'));
        $this->assertFalse($this->holds($payrollEditor, 'fees.void'));
        $this->assertFalse($this->holds($payrollEditor, 'wallet.edit'));

        $this->assertTrue($this->holds($walletManager, 'wallet.edit'));
        $this->assertTrue($this->holds($walletManager, 'wallet.delete'));
        $this->assertFalse($this->holds($walletManager, 'payroll.delete'));
        $this->assertFalse($this->holds($walletManager, 'fees.void'));

        foreach (self::NEW as $key) {
            $this->assertFalse($this->holds($viewer, $key), "a role that could not do it before must not gain $key");
        }

        // Direct grants follow too.
        $this->assertTrue($direct->fresh()->hasDirectPermission('fees.void'));
        $this->assertFalse($direct->fresh()->hasDirectPermission('payroll.delete'));

        // The super admin holds all four; the admin the ones whose old permission it still had.
        foreach (self::NEW as $key) {
            $this->assertTrue($this->holds($this->role('super-admin'), $key), "super-admin $key");
        }
        $this->assertTrue($this->holds($this->role('admin'), 'fees.void'));
        $this->assertTrue($this->holds($this->role('admin'), 'wallet.delete'));
        $this->assertFalse($this->holds($this->role('admin'), 'payroll.delete'), 'the admin had no payroll.edit left, so it does not gain payroll.delete');

        // The accountant is the one default grant that does not depend on the old permission.
        $this->assertTrue($this->holds($this->role('accountant'), 'fees.void'));
        $this->assertFalse($this->holds($this->role('accountant'), 'payroll.delete'));

        // Nothing else moves.
        $this->assertFalse($this->holds($this->role('teacher'), 'fees.void'));
        $this->assertFalse($this->holds($this->role('receptionist'), 'wallet.edit'));

        // The permission cache was refreshed: a real user sees it straight away.
        $user = User::create(['name' => 'Lead', 'username' => 'lead', 'password' => bcrypt('x'), 'is_active' => true]);
        $user->assignRole('fee-structure-admin');
        $this->assertTrue($user->can('fees.void'));
    }

    public function test_the_migration_only_adds_and_is_idempotent(): void
    {
        $structure = Role::create(['name' => 'fee-structure-admin', 'guard_name' => 'web'])->givePermissionTo(['fees.view', 'fees.masters.delete']);
        $this->asBeforeTheRelease();

        $this->runMigration();
        $after = $structure->fresh()->permissions->pluck('name')->sort()->values()->all();
        $counts = [Permission::count(), \DB::table('role_has_permissions')->count()];

        $this->runMigration();

        $this->assertSame($after, $structure->fresh()->permissions->pluck('name')->sort()->values()->all());
        $this->assertSame($counts, [Permission::count(), \DB::table('role_has_permissions')->count()]);
        $this->assertSame(['fees.masters.delete', 'fees.view', 'fees.void'], $after, 'the old permission is kept: it only adds');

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
