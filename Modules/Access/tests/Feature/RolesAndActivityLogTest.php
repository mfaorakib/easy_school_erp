<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Access\Models\ActivityLog;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Roles (no Trash — Spatie roles have no deleted_at; deleting is guarded instead) and the
 * view-only activity log, plus a smoke test that opens every page of the Access module.
 */
class RolesAndActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_custom_roles_can_be_created_edited_and_deleted_but_system_roles_cannot(): void
    {
        $this->post(route('access.roles.store'), ['name' => 'Exam Cell'])->assertRedirect();
        $role = Role::where('name', 'Exam Cell')->firstOrFail();

        // Matrix: tick two permissions (checkbox list), then a clean save of one.
        $this->put(route('access.roles.update', $role), ['permissions' => ['students.view', 'academic.view']])->assertRedirect();
        $this->assertSame(['academic.view', 'students.view'], $role->fresh()->permissions->pluck('name')->sort()->values()->all());
        $this->put(route('access.roles.update', $role), ['permissions' => ['students.view']]);
        $this->assertSame(['students.view'], $role->fresh()->permissions->pluck('name')->all());

        // A duplicate or oddly-written name is a field error.
        $this->post(route('access.roles.store'), ['name' => 'exam cell'])->assertSessionHasErrors('name');
        $this->post(route('access.roles.store'), ['name' => '<script>'])->assertSessionHasErrors('name');

        // In use -> refused; free -> deleted.
        $user = User::create(['name' => 'Holder', 'username' => 'holder', 'password' => 'Secret#123', 'is_active' => true]);
        $user->assignRole($role);
        $this->delete(route('access.roles.destroy', $role))->assertSessionHas('error');
        $this->assertNotNull(Role::find($role->id));
        $user->removeRole($role);
        $this->delete(route('access.roles.destroy', $role))->assertSessionHas('status');
        $this->assertNull(Role::find($role->id));

        // The built-in roles never go.
        $teacher = Role::findByName('teacher');
        $this->delete(route('access.roles.destroy', $teacher))->assertSessionHas('error');
        $this->assertNotNull(Role::find($teacher->id));
    }

    public function test_the_role_list_is_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 15) as $i) {
            Role::create(['name' => sprintf('Custom %02d', $i), 'guard_name' => 'web']);
        }

        // 9 system + 15 custom = 24 roles.
        $this->get(route('access.roles.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–20 of 24');
        $this->get(route('access.roles.index', ['q' => 'Custom 07']))->assertOk()->assertSee('Custom 07')->assertDontSee('Custom 08');
        $this->get(route('access.roles.index', ['type' => 'custom', 'per_page' => 50]))
            ->assertViewHas('roles', fn ($p) => $p->total() === 15);
        $this->get(route('access.roles.index', ['type' => 'system']))
            ->assertViewHas('roles', fn ($p) => $p->total() === 9);
    }

    public function test_the_activity_log_is_view_only_paginated_filterable_and_numbered(): void
    {
        foreach (range(1, 35) as $i) {
            ActivityLog::create(['action' => $i % 2 ? 'user.created' : 'role.created', 'description' => "Entry number {$i}", 'causer_name' => 'Tester']);
        }

        $this->get(route('access.activity-logs.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of');
        $this->get(route('access.activity-logs.index', ['action' => 'role.created', 'per_page' => 50]))
            ->assertViewHas('logs', fn ($p) => $p->total() === 17);
        $this->get(route('access.activity-logs.index', ['q' => 'Entry number 7']))->assertOk()->assertSee('Entry number 7')->assertDontSee('Entry number 8');
        $this->get(route('access.activity-logs.index', ['from' => 'not-a-date']))->assertSessionHasErrors('from');

        // An audit trail has no way to edit, delete or trash an entry.
        $log = ActivityLog::first();
        $this->get(route('access.activity-logs.show', $log))->assertOk()->assertSee($log->description);
        $this->assertFalse(Route::has('access.activity-logs.destroy'));
        $this->assertFalse(Route::has('access.activity-logs.update'));
        $this->delete('/access/activity-logs/'.$log->id)->assertStatus(405);
    }

    public function test_a_user_without_the_permission_cannot_open_the_log_or_the_role_screens(): void
    {
        $this->actingAsRole('teacher');
        $this->get(route('access.activity-logs.index'))->assertForbidden();
        $this->get(route('access.roles.index'))->assertForbidden();
        $this->post(route('access.roles.store'), ['name' => 'Sneaky'])->assertForbidden();
        $this->delete(route('access.roles.destroy', Role::findByName('teacher')))->assertForbidden();
    }

    /** Blade errors are otherwise invisible: open every page of the module as the super admin. */
    public function test_every_access_page_renders(): void
    {
        $person = User::create(['name' => 'Smoke Person', 'username' => 'smoke', 'email' => 'smoke@x.test', 'password' => 'Secret#123', 'is_active' => true]);
        $person->assignRole('teacher');
        $trashed = User::create(['name' => 'Trashed Person', 'username' => 'trashedone', 'password' => 'Secret#123', 'is_active' => true]);
        $trashed->delete();
        $log = ActivityLog::create(['action' => 'user.created', 'description' => 'Smoke', 'causer_name' => 'Tester', 'properties' => ['before' => [], 'after' => ['teacher']]]);
        $custom = Role::create(['name' => 'Smoke Role', 'guard_name' => 'web']);

        $pages = [
            route('access.users.index'),
            route('access.users.index', ['trashed' => 1]),
            route('access.users.index', ['q' => 'smoke', 'role' => 'teacher', 'status' => 'active', 'per_page' => 10]),
            route('access.users.create'),
            route('access.users.show', $person),
            route('access.users.edit', $person),
            route('access.roles.index'),
            route('access.roles.create'),
            route('access.roles.show', $custom),
            route('access.roles.show', Role::findByName('admin')),
            route('access.roles.edit', $custom),
            route('access.roles.edit', Role::findByName('super-admin')),
            route('access.activity-logs.index'),
            route('access.activity-logs.show', $log),
            route('profile.edit'),
            route('dashboard'),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        // The user list shows the trashed row's Restore / Force-delete buttons, not View / Edit / Delete.
        $this->get(route('access.users.index', ['trashed' => 1]))
            ->assertSee(route('access.users.restore', $trashed->id), false)
            ->assertSee(route('access.users.force', $trashed->id), false);
    }
}
