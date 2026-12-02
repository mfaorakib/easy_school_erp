<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Access\Models\ActivityLog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * QA PE-1 (critical): a non-super-admin `admin` could give anyone — themselves included — the
 * `super-admin` role, and open a super-admin's edit form to take the account over.
 *
 * The rules, enforced on the server (these tests post forged requests, they never rely on a hidden button):
 *  - only a super admin may grant/revoke `super-admin`, or edit / reset / deactivate / delete a super-admin account;
 *  - nobody may hand out a role higher than their own (one that carries a permission they lack);
 *  - nobody changes their own roles;
 *  - a password changes only through the explicit reset action, never as a side effect of editing.
 */
class UserEscalationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function user(string $name, ?string $role = null): User
    {
        $u = User::create(['name' => $name, 'username' => strtolower(str_replace(' ', '', $name)), 'email' => strtolower(str_replace(' ', '', $name)).'@x.test', 'password' => 'Secret#123', 'is_active' => true]);
        if ($role) {
            $u->assignRole($role);
        }

        return $u;
    }

    private function roles(User $u): array
    {
        return $u->fresh()->roles->pluck('name')->sort()->values()->all();
    }

    public function test_an_admin_cannot_give_the_super_admin_role_to_anyone_nor_to_themselves(): void
    {
        $admin = $this->actingAsRole('admin');
        $victim = $this->user('Plain Teacher', 'teacher');
        $supers = User::role('super-admin')->count();   // the seeded owner account

        // To somebody else, on the dedicated role action ...
        $this->put(route('access.users.roles', $victim), ['roles' => ['teacher', 'super-admin']])->assertForbidden();
        $this->assertSame(['teacher'], $this->roles($victim));

        // ... to themselves ...
        $this->put(route('access.users.roles', $admin), ['roles' => ['admin', 'super-admin']])->assertSessionHasErrors('roles');
        $this->assertSame(['admin'], $this->roles($admin));

        // ... and while creating an account, which must not leave a half-made user behind.
        $this->post(route('access.users.store'), [
            'name' => 'Sneaky', 'username' => 'sneaky', 'is_active' => 1,
            'password' => 'Secret#123', 'password_confirmation' => 'Secret#123', 'roles' => ['super-admin'],
        ])->assertForbidden();
        $this->assertNull(User::where('username', 'sneaky')->first());
        $this->assertSame($supers, User::role('super-admin')->count());
    }

    public function test_an_admin_cannot_open_or_change_a_super_admin_account(): void
    {
        $boss = $this->user('The Boss', 'super-admin');
        $before = $boss->fresh()->password;

        $this->actingAsRole('admin');

        $this->get(route('access.users.show', $boss))->assertForbidden();
        $this->get(route('access.users.edit', $boss))->assertForbidden();   // the form with the email + password fields
        $this->put(route('access.users.update', $boss), ['name' => 'Hacked', 'email' => 'me@evil.test', 'username' => 'boss'])->assertForbidden();
        $this->put(route('access.users.password', $boss), ['password' => 'Taken#Over99', 'password_confirmation' => 'Taken#Over99'])->assertForbidden();
        $this->put(route('access.users.roles', $boss), ['roles' => []])->assertForbidden();
        $this->post(route('access.users.status', $boss))->assertForbidden();
        $this->delete(route('access.users.destroy', $boss))->assertForbidden();

        $boss->refresh();
        $this->assertSame('The Boss', $boss->name);
        $this->assertSame($before, $boss->password);
        $this->assertTrue($boss->is_active);
        $this->assertNull($boss->deleted_at);
        $this->assertSame(['super-admin'], $this->roles($boss));

        // And they do not even see the account: not in the list, not in the trash, not by bulk id.
        $this->get(route('access.users.index'))->assertOk()->assertDontSee('The Boss');
        $this->post(route('access.users.bulk'), ['action' => 'delete', 'ids' => [$boss->id]]);
        $this->assertNull($boss->fresh()->deleted_at);
    }

    public function test_a_trashed_super_admin_cannot_be_restored_or_destroyed_by_an_admin(): void
    {
        $boss = $this->user('The Boss', 'super-admin');
        $boss->delete();
        $this->actingAsRole('admin');

        $this->post(route('access.users.restore', $boss->id))->assertNotFound();
        $this->delete(route('access.users.force', $boss->id))->assertNotFound();
        $this->post(route('access.users.bulk'), ['action' => 'force', 'ids' => [$boss->id]]);
        $this->get(route('access.users.index', ['trashed' => 1]))->assertOk()->assertDontSee('The Boss');

        $this->assertNotNull(User::withTrashed()->find($boss->id));
        $this->assertNotNull(User::withTrashed()->find($boss->id)->deleted_at);
    }

    public function test_a_super_admin_can_do_all_of_it(): void
    {
        $me = $this->actingAsRole('super-admin');
        $other = $this->user('Second Boss', 'super-admin');
        $victim = $this->user('Plain Teacher', 'teacher');

        $this->put(route('access.users.roles', $victim), ['roles' => ['teacher', 'super-admin']])->assertRedirect();
        $this->assertSame(['super-admin', 'teacher'], $this->roles($victim));

        $this->get(route('access.users.edit', $other))->assertOk();
        $this->put(route('access.users.update', $other), ['name' => 'Renamed Boss', 'username' => 'secondboss', 'email' => 'secondboss@x.test', 'is_active' => 1])->assertRedirect();
        $this->assertSame('Renamed Boss', $other->fresh()->name);

        // ... but still not themselves.
        $this->put(route('access.users.roles', $me), ['roles' => ['teacher']])->assertSessionHasErrors('roles');
        $this->assertSame(['super-admin'], $this->roles($me));
    }

    /** The role matrix: who may hand out which role. */
    public function test_nobody_can_hand_out_a_role_higher_than_their_own(): void
    {
        // A custom role that may manage users but holds only a few permissions.
        $manager = Role::create(['name' => 'user-manager', 'guard_name' => 'web']);
        $manager->givePermissionTo(['dashboard.view', 'users.view', 'users.assign_role', 'users.edit', 'students.view']);
        $weak = Role::create(['name' => 'read-only', 'guard_name' => 'web']);
        $weak->givePermissionTo(['students.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $actor = $this->user('Manager Mo');
        $actor->assignRole('user-manager');
        $this->actingAs($actor);
        $target = $this->user('Target Tim');

        $cases = [
            // role           => may the user-manager give it?
            'read-only' => true,        // subset of their permissions
            'student' => false,         // carries online_exam.take, which they lack
            'teacher' => false,
            'accountant' => false,
            'admin' => false,
            'super-admin' => false,
        ];

        foreach ($cases as $role => $allowed) {
            $this->put(route('access.users.roles', $target), ['roles' => [$role]]);
            $this->assertSame($allowed, $target->fresh()->hasRole($role), "user-manager giving {$role}");
            $target->fresh()->syncRoles([]);
        }

        // The same person cannot strip a higher role the target already holds, either.
        $target->assignRole('admin');
        $this->put(route('access.users.roles', $target), ['roles' => ['read-only']])->assertRedirect();
        $this->assertSame(['admin', 'read-only'], $this->roles($target));
    }

    public function test_an_admin_can_give_every_role_except_super_admin(): void
    {
        $this->actingAsRole('admin');
        $target = $this->user('Target Tim');

        foreach (['teacher', 'accountant', 'receptionist', 'librarian', 'driver', 'student', 'parent', 'admin'] as $role) {
            $this->put(route('access.users.roles', $target), ['roles' => [$role]])->assertRedirect();
            $this->assertSame([$role], $this->roles($target), "admin giving {$role}");
        }
    }

    public function test_a_role_editor_cannot_raise_a_role_above_their_own_level(): void
    {
        $editor = Role::create(['name' => 'role-editor', 'guard_name' => 'web']);
        $editor->givePermissionTo(['dashboard.view', 'roles.view', 'roles.edit', 'students.view']);
        $target = Role::create(['name' => 'helper', 'guard_name' => 'web']);
        $target->givePermissionTo(['library.view']);   // the editor does NOT hold this one
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $actor = $this->user('Editor Ed');
        $actor->assignRole('role-editor');
        $this->actingAs($actor);

        // Cannot edit the super-admin role at all (and never see its matrix).
        $super = Role::where('name', 'super-admin')->first();
        $this->get(route('access.roles.edit', $super))->assertForbidden();
        $this->put(route('access.roles.update', $super), ['permissions' => ['students.view']])->assertForbidden();

        // Cannot give a role a permission they do not hold themselves ...
        $this->put(route('access.roles.update', $target), ['permissions' => ['library.view', 'fees.collect']])->assertForbidden();
        $this->assertSame(['library.view'], $target->fresh()->permissions->pluck('name')->all());

        // ... nor give THEMSELVES more through their own role.
        $this->put(route('access.roles.update', $editor), ['permissions' => ['roles.edit', 'users.delete']])->assertForbidden();
        $this->assertFalse($editor->fresh()->hasPermissionTo('users.delete'));

        // A permission they hold is fine, and one they cannot manage is left as it is.
        $this->put(route('access.roles.update', $target), ['permissions' => ['students.view']])->assertRedirect();
        $this->assertSame(['library.view', 'students.view'], $target->fresh()->permissions->pluck('name')->sort()->values()->all());
    }

    public function test_the_password_changes_only_through_the_explicit_reset_action(): void
    {
        $victim = $this->user('Plain Teacher', 'teacher');
        $before = $victim->fresh()->password;

        // `admin` holds users.edit and users.reset_password; a role with only users.edit must not reset.
        $editor = Role::create(['name' => 'editor-only', 'guard_name' => 'web']);
        $editor->givePermissionTo(['dashboard.view', 'users.view', 'users.edit']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $actor = $this->user('Editor Ed');
        $actor->assignRole('editor-only');
        $this->actingAs($actor);

        // Editing the account with a password in the payload changes nothing about the password.
        $this->put(route('access.users.update', $victim), [
            'name' => 'Plain Teacher', 'username' => 'plainteacher', 'email' => 'plainteacher@x.test', 'is_active' => 1,
            'password' => 'Sneaky#Reset1', 'password_confirmation' => 'Sneaky#Reset1',
        ])->assertRedirect();
        $this->assertSame($before, $victim->fresh()->password);

        // The reset action needs its own permission.
        $this->put(route('access.users.password', $victim), ['password' => 'Sneaky#Reset1', 'password_confirmation' => 'Sneaky#Reset1'])->assertForbidden();
        $this->assertSame($before, $victim->fresh()->password);

        // An admin may reset — with the password policy applied, the session ended and an audit entry written.
        $this->actingAsRole('admin');
        $this->put(route('access.users.password', $victim), ['password' => '12345678', 'password_confirmation' => '12345678'])->assertSessionHasErrors('password');
        $this->put(route('access.users.password', $victim), ['password' => 'Fresh#Pass42', 'password_confirmation' => 'Fresh#Pass42'])->assertSessionHas('status');

        $victim->refresh();
        $this->assertNotSame($before, $victim->password);
        $this->assertTrue(Hash::check('Fresh#Pass42', $victim->password));
        $this->assertTrue(ActivityLog::where('action', 'user.password_reset')->exists());
    }

    public function test_the_permission_for_user_management_exists_and_the_super_admin_holds_it(): void
    {
        foreach (['users.create', 'users.edit', 'users.delete', 'users.reset_password'] as $p) {
            $this->assertNotNull(Permission::where('name', $p)->first(), $p);
            $this->assertTrue(Role::findByName('super-admin')->hasPermissionTo($p));
            $this->assertTrue(Role::findByName('admin')->hasPermissionTo($p));
            $this->assertFalse(Role::findByName('teacher')->hasPermissionTo($p));
        }
    }
}
