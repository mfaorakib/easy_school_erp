<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Models\ActivityLog;
use Tests\TestCase;

/**
 * Users follow the system-wide trash contract (see FeeGroupTrashTest): soft delete -> Trash tab ->
 * restore -> force delete, bulk actions, search and serial numbers; plus the user-specific rules
 * (activate/deactivate, never your own account, unique login values stay claimed while trashed).
 */
class UserTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->me = $this->actingAsRole('super-admin');
    }

    private function person(string $name = 'Zebra Person', ?string $role = 'teacher'): User
    {
        $key = strtolower(str_replace(' ', '', $name));
        $u = User::create(['name' => $name, 'username' => $key, 'email' => $key.'@x.test', 'password' => 'Secret#123', 'is_active' => true]);
        if ($role) {
            $u->assignRole($role);
        }

        return $u;
    }

    public function test_delete_trashes_the_user_the_trash_tab_lists_it_and_restore_brings_it_back(): void
    {
        $u = $this->person();

        $this->delete(route('access.users.destroy', $u))->assertRedirect();
        $this->assertSoftDeleted($u);
        $this->assertTrue(ActivityLog::where('action', 'user.deleted')->exists());

        $this->get(route('access.users.index'))->assertOk()
            ->assertViewHas('users', fn ($p) => ! $p->contains('id', $u->id));
        $this->get(route('access.users.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('users', fn ($p) => $p->total() === 1 && $p->first()->is($u));

        // A trashed account cannot sign in.
        $this->post('/logout');
        $this->post('/login', ['identifier' => $u->username, 'password' => 'Secret#123'])->assertSessionHasErrors('identifier');

        $this->actingAs($this->me);
        $this->post(route('access.users.restore', $u->id))->assertRedirect();
        $this->assertNotSoftDeleted($u);
        $this->assertTrue(ActivityLog::where('action', 'user.restored')->exists());
    }

    public function test_force_delete_only_works_on_a_trashed_user(): void
    {
        $live = $this->person('Live One');
        $this->delete(route('access.users.force', $live->id))->assertSessionHas('error');
        $this->assertNotNull(User::find($live->id));

        $gone = $this->person('Gone One');
        $gone->delete();
        $this->delete(route('access.users.force', $gone->id))->assertSessionHas('status');
        $this->assertNull(User::withTrashed()->find($gone->id));
        $this->assertTrue(ActivityLog::where('action', 'user.force_deleted')->exists());
    }

    public function test_bulk_delete_restore_and_force(): void
    {
        $a = $this->person('Alpha One');
        $b = $this->person('Beta Two');

        $this->post(route('access.users.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('access.users.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('access.users.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(User::withTrashed()->find($b->id));

        $this->post(route('access.users.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_you_cannot_delete_or_deactivate_your_own_account(): void
    {
        $this->delete(route('access.users.destroy', $this->me))->assertSessionHas('error');
        $this->post(route('access.users.bulk'), ['action' => 'delete', 'ids' => [$this->me->id]])->assertSessionHas('error');
        $this->post(route('access.users.status', $this->me))->assertSessionHasErrors('is_active');
        $this->put(route('access.users.update', $this->me), ['name' => 'Me', 'username' => $this->me->username, 'is_active' => 0])->assertSessionHasErrors('is_active');

        $this->assertNull($this->me->fresh()->deleted_at);
        $this->assertTrue($this->me->fresh()->is_active);
    }

    public function test_deactivate_and_activate_toggle_sign_in(): void
    {
        $u = $this->person();

        $this->post(route('access.users.status', $u))->assertSessionHas('status');
        $this->assertFalse($u->fresh()->is_active);
        $this->get(route('access.users.index', ['status' => 'inactive']))->assertViewHas('users', fn ($p) => $p->total() === 1 && $p->first()->is($u));
        $this->get(route('access.users.index', ['status' => 'active']))->assertViewHas('users', fn ($p) => ! $p->contains('id', $u->id));

        $this->post(route('access.users.status', $u));
        $this->assertTrue($u->fresh()->is_active);
        $this->assertTrue(ActivityLog::where('action', 'user.deactivated')->exists());
        $this->assertTrue(ActivityLog::where('action', 'user.activated')->exists());
    }

    public function test_create_and_edit_validate_the_details(): void
    {
        $existing = $this->person('Taken Person');

        $this->post(route('access.users.store'), [
            'name' => 'New Person', 'username' => 'newperson', 'email' => 'newperson@x.test', 'phone' => 'abc', 'is_active' => 1,
            'password' => 'Secret#123', 'password_confirmation' => 'Secret#123',
        ])->assertSessionHasErrors('phone');

        // Nothing to sign in with.
        $this->post(route('access.users.store'), ['name' => 'No Login', 'is_active' => 1, 'password' => 'Secret#123', 'password_confirmation' => 'Secret#123'])
            ->assertSessionHasErrors('username');

        // Weak password.
        $this->post(route('access.users.store'), ['name' => 'Weak Pw', 'username' => 'weakpw', 'is_active' => 1, 'password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertSessionHasErrors('password');

        // A login value of a TRASHED user stays claimed, and the message says where to look.
        $existing->delete();
        $this->post(route('access.users.store'), ['name' => 'Clash', 'username' => 'takenperson', 'is_active' => 1, 'password' => 'Secret#123', 'password_confirmation' => 'Secret#123'])
            ->assertSessionHasErrors(['username' => __('a11.taken')]);

        $this->post(route('access.users.store'), [
            'name' => 'New Person', 'username' => 'newperson', 'email' => 'newperson@x.test', 'phone' => '01712345678', 'is_active' => 1,
            'password' => 'Secret#123', 'password_confirmation' => 'Secret#123', 'roles' => ['teacher'],
        ])->assertRedirect();
        $new = User::where('username', 'newperson')->firstOrFail();
        $this->assertTrue($new->hasRole('teacher'));
        $this->assertTrue($new->is_active);
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $this->person(sprintf('Pupil %02d', $i), null);
        }

        $this->get(route('access.users.index', ['per_page' => 10, 'page' => 2, 'q' => 'Pupil']))
            ->assertOk()->assertSee('Pupil 11')->assertDontSee('Pupil 01')->assertSee('Showing 11–20 of 25');

        $this->get(route('access.users.index', ['q' => 'Pupil 07']))->assertOk()->assertSee('Pupil 07')->assertDontSee('Pupil 08');
    }

    public function test_a_user_without_the_permissions_cannot_manage_users(): void
    {
        $u = $this->person();
        $this->actingAsRole('teacher');

        $this->get(route('access.users.index'))->assertForbidden();
        $this->get(route('access.users.create'))->assertForbidden();
        $this->delete(route('access.users.destroy', $u))->assertForbidden();
        $this->post(route('access.users.restore', $u->id))->assertForbidden();
        $this->delete(route('access.users.force', $u->id))->assertForbidden();
        $this->post(route('access.users.bulk'), ['action' => 'delete', 'ids' => [$u->id]])->assertForbidden();
        $this->post(route('access.users.status', $u))->assertForbidden();
        $this->put(route('access.users.password', $u), ['password' => 'Fresh#Pass42', 'password_confirmation' => 'Fresh#Pass42'])->assertForbidden();
        $this->assertNull($u->fresh()->deleted_at);
    }
}
