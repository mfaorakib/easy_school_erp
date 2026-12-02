<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Chat\Models\ChatBlock;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Models\ChatGroupMember;
use Modules\Chat\Models\ChatMessage;
use Modules\Chat\Services\ChatService;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/**
 * Chat: contacts (CH-1), the group form + its URL (CH-2), groups on the trash contract, and block / unblock / block again.
 */
class ChatContactsAndGroupsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    private int $otherClass;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->placement = $this->classAndSection();
        $this->otherClass = SchoolClass::create(['name' => 'Class Z', 'is_active' => true])->id;
    }

    /** A teacher user who teaches the test class only. */
    private function teacher(): User
    {
        $user = $this->actingAsRole('teacher');
        $staff = Staff::create(['user_id' => $user->id, 'full_name' => 'Rokeya', 'is_active' => true]);
        $subject = Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true]);
        SubjectAssignment::create($this->placement + ['subject_id' => $subject->id, 'teacher_id' => $staff->id, 'is_active' => true]);

        return $user;
    }

    /** @return array{student:User, guardian:User} the login accounts of one admitted child */
    private function family(string $name, int $classId): array
    {
        $student = app(StudentAdmissionService::class)->admit([
            'first_name' => $name, 'guardian_name' => $name.' Parent', 'guardian_mobile' => '0171'.random_int(1000000, 9999999),
            'class_id' => $classId, 'section_id' => $this->placement['section_id'],
        ]);
        $student = $student->fresh();

        return ['student' => $student->user, 'guardian' => $student->guardian->user];
    }

    // ------------------------------------------------------------------ CH-1

    public function test_a_teacher_sees_only_the_students_and_parents_of_their_own_classes(): void
    {
        $mine = $this->family('Inclass', $this->placement['class_id']);
        $theirs = $this->family('Outofclass', $this->otherClass);
        $colleague = User::create(['name' => 'Colleague', 'username' => 'colleague', 'password' => bcrypt('x'), 'is_active' => true]);
        $colleague->assignRole('teacher');
        $this->teacher();

        $names = fn () => $this->get(route('chat.contacts', ['per_page' => 100]))->assertOk()->viewData('users')->pluck('name')->all();
        $seen = $names();

        $this->assertContains($mine['student']->name, $seen);
        $this->assertContains($mine['guardian']->name, $seen);
        $this->assertNotContains($theirs['student']->name, $seen);
        $this->assertNotContains($theirs['guardian']->name, $seen);
        $this->assertContains('Colleague', $seen); // staff stay reachable
    }

    public function test_an_admin_still_sees_everyone(): void
    {
        $theirs = $this->family('Outofclass', $this->otherClass);
        $this->actingAsRole('admin');

        $this->get(route('chat.contacts', ['per_page' => 100]))->assertOk()
            ->assertViewHas('users', fn ($p) => $p->pluck('name')->contains($theirs['student']->name));
    }

    public function test_a_teacher_cannot_start_a_thread_with_someone_outside_their_classes(): void
    {
        $mine = $this->family('Inclass', $this->placement['class_id']);
        $theirs = $this->family('Outofclass', $this->otherClass);
        $this->teacher();

        $this->post(route('chat.send', $theirs['guardian']), ['body' => 'hello'])->assertSessionHasErrors('recipient');
        $this->assertSame(0, ChatMessage::count());

        $this->post(route('chat.send', $mine['guardian']), ['body' => 'hello'])->assertSessionHasNoErrors();
        $this->assertSame(1, ChatMessage::count());
    }

    public function test_the_contact_list_is_paginated_searchable_and_filterable(): void
    {
        $this->actingAsRole('admin');
        foreach (range(1, 25) as $i) {
            User::create(['name' => sprintf('Person %02d', $i), 'username' => 'p'.$i, 'email' => "p$i@example.com", 'password' => bcrypt('x'), 'is_active' => true])->assignRole('librarian');
        }

        $this->get(route('chat.contacts', ['per_page' => 10, 'page' => 2]))->assertOk()
            ->assertViewHas('users', fn ($p) => $p->currentPage() === 2 && $p->count() === 10 && $p->total() >= 25); // (+ any seeded users)
        $this->get(route('chat.contacts', ['q' => 'Person 07']))->assertOk()->assertSee('Person 07')->assertDontSee('Person 08');
        $this->get(route('chat.contacts', ['role' => 'librarian', 'per_page' => 100]))->assertViewHas('users', fn ($p) => $p->total() === 25);
        $this->get(route('chat.contacts', ['role' => 'driver']))->assertViewHas('users', fn ($p) => $p->total() === 0);
    }

    public function test_block_unblock_and_block_again_does_not_break_on_the_unique_key(): void
    {
        $me = $this->actingAsRole('admin');
        $other = User::create(['name' => 'Other', 'username' => 'other', 'password' => bcrypt('x'), 'is_active' => true]);

        $this->post(route('chat.block', $other))->assertRedirect();
        $this->assertTrue(app(ChatService::class)->isBlocked($me->id, $other->id));

        $this->delete(route('chat.unblock', $other))->assertRedirect();
        $this->assertFalse(app(ChatService::class)->isBlocked($me->id, $other->id));

        // The unblocked row is only soft-deleted; blocking again used to insert a second row -> 500.
        $this->post(route('chat.block', $other))->assertRedirect();
        $this->assertTrue(app(ChatService::class)->isBlocked($me->id, $other->id));
        $this->assertSame(1, ChatBlock::withTrashed()->count());

        $this->get(route('chat.contacts', ['blocked' => 1]))->assertOk()->assertSee('Other');
    }

    // ------------------------------------------------------------------ CH-2

    public function test_the_create_group_form_lives_at_groups_create_and_the_old_url_still_works(): void
    {
        $this->actingAsRole('admin');

        $this->get('/chat/groups/create')->assertOk()->assertSee('data-cb-filter', false); // the searchable member list
        $this->get('/chat/groups-create')->assertRedirect('/chat/groups/create');
        $this->assertSame('/chat/groups/create', route('chat.groups.create', [], false));

        // Both the new and the old POST URL save a group.
        $this->post('/chat/groups', ['name' => 'New way', 'type' => 'open'])->assertSessionHasNoErrors();
        $this->post('/chat/groups-create', ['name' => 'Old way', 'type' => 'open'])->assertSessionHasNoErrors();
        $this->assertSame(2, ChatGroup::count());
    }

    public function test_members_are_ticked_in_the_form_and_become_members(): void
    {
        $admin = $this->actingAsRole('admin');
        $a = User::create(['name' => 'Alpha', 'username' => 'alpha', 'password' => bcrypt('x'), 'is_active' => true]);
        $b = User::create(['name' => 'Beta', 'username' => 'beta', 'password' => bcrypt('x'), 'is_active' => true]);

        $this->post(route('chat.groups.store'), ['name' => 'Staff room', 'type' => 'open', 'members' => [$a->id, $b->id]])->assertSessionHasNoErrors();

        $group = ChatGroup::firstOrFail();
        $this->assertEqualsCanonicalizing([$admin->id, $a->id, $b->id], $group->members()->pluck('user_id')->all());
        $this->assertSame('admin', $group->members()->where('user_id', $admin->id)->value('role'));
    }

    public function test_a_teacher_cannot_add_students_outside_their_classes_to_a_group(): void
    {
        $theirs = $this->family('Outofclass', $this->otherClass);
        $mine = $this->family('Inclass', $this->placement['class_id']);
        $teacher = $this->teacher();

        $this->post(route('chat.groups.store'), ['name' => 'Mixed', 'type' => 'open', 'members' => [$theirs['student']->id, $mine['student']->id]])->assertSessionHasNoErrors();

        $members = ChatGroup::firstOrFail()->members()->pluck('user_id')->all();
        $this->assertContains($mine['student']->id, $members);
        $this->assertNotContains($theirs['student']->id, $members);
        $this->assertContains($teacher->id, $members);
    }

    // ----------------------------------------------------------------- groups: trash contract

    private function group(User $admin, string $name = 'Zebra group'): ChatGroup
    {
        return app(ChatService::class)->createGroup(['name' => $name, 'type' => 'open'], $admin->id);
    }

    public function test_group_lifecycle_for_its_admin(): void
    {
        $admin = $this->actingAsRole('librarian')->givePermissionTo('chat.use');
        $g = $this->group($admin);

        $this->get(route('chat.groups.index'))->assertOk()->assertSee('Zebra group');
        $this->delete(route('chat.groups.destroy', $g))->assertRedirect();
        $this->assertSoftDeleted($g);

        $this->get(route('chat.groups.index'))->assertViewHas('groups', fn ($p) => $p->total() === 0);
        $this->get(route('chat.groups.index', ['trashed' => 1]))->assertViewHas('groups', fn ($p) => $p->total() === 1);

        $this->post(route('chat.groups.restore', $g->id))->assertRedirect();
        $this->assertNotSoftDeleted($g);

        $this->delete(route('chat.groups.force', $g->id))->assertSessionHas('error'); // live: never forced
        $g->delete();
        $this->delete(route('chat.groups.force', $g->id))->assertSessionHas('status');
        $this->assertNull(ChatGroup::withTrashed()->find($g->id));
        $this->assertSame(0, ChatGroupMember::count()); // members go with it
    }

    public function test_only_a_group_admin_can_edit_delete_restore_or_force(): void
    {
        $owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => bcrypt('x'), 'is_active' => true]);
        $g = $this->group($owner);
        $member = $this->actingAsRole('librarian')->givePermissionTo('chat.use');
        app(ChatService::class)->addMember($g, $member->id);

        $this->get(route('chat.groups.edit', $g))->assertForbidden();
        $this->put(route('chat.groups.update', $g), ['name' => 'Hijack', 'type' => 'open'])->assertForbidden();
        $this->delete(route('chat.groups.destroy', $g))->assertForbidden();

        $g->delete();
        $this->post(route('chat.groups.restore', $g->id))->assertNotFound(); // not in the trash this user may touch
        $this->delete(route('chat.groups.force', $g->id))->assertNotFound();
        $this->assertSoftDeleted($g);
        $this->post(route('chat.groups.bulk'), ['action' => 'restore', 'ids' => [$g->id]]);
        $this->assertSoftDeleted($g);
    }

    public function test_a_group_admin_can_edit_and_the_list_is_paginated_with_serials(): void
    {
        $admin = $this->actingAsRole('librarian')->givePermissionTo('chat.use');
        foreach (range(1, 25) as $i) {
            $this->group($admin, sprintf('Group %02d', $i));
        }
        $g = ChatGroup::where('name', 'Group 03')->firstOrFail();

        $this->get(route('chat.groups.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 25');
        $this->get(route('chat.groups.index', ['q' => 'Group 07']))->assertOk()->assertSee('Group 07')->assertDontSee('Group 08');

        $this->get(route('chat.groups.edit', $g))->assertOk()->assertSee('Group 03');
        $this->put(route('chat.groups.update', $g), ['name' => 'Renamed', 'type' => 'admin_only'])->assertSessionHasNoErrors();
        $this->assertSame('admin_only', $g->fresh()->type);
        $this->assertSame('Renamed', $g->fresh()->name);
    }

    public function test_the_members_page_adds_promotes_and_removes_with_the_last_admin_protected(): void
    {
        $admin = $this->actingAsRole('librarian')->givePermissionTo('chat.use');
        $other = User::create(['name' => 'Zed Member', 'username' => 'zed', 'password' => bcrypt('x'), 'is_active' => true]);
        $g = $this->group($admin);

        $this->get(route('chat.groups.members', $g))->assertOk()->assertSee('Zed Member'); // offered in the add list
        $this->post(route('chat.groups.members.add', $g), ['user_id' => $other->id])->assertSessionHasNoErrors();
        $this->get(route('chat.groups.members', $g))->assertOk()->assertViewHas('members', fn ($p) => $p->total() === 2);

        $this->put(route('chat.groups.members.role', [$g, $other->id]), ['role' => 'admin'])->assertRedirect();
        $this->put(route('chat.groups.members.role', [$g, $other->id]), ['role' => 'member']);
        $this->put(route('chat.groups.members.role', [$g, $admin->id]), ['role' => 'member'])->assertSessionHasErrors('group'); // last admin

        $this->delete(route('chat.groups.members.remove', [$g, $other->id]))->assertRedirect();
        $this->assertFalse(app(ChatService::class)->isMember($g, $other->id));
    }

    public function test_each_group_in_the_list_shows_its_own_last_message(): void
    {
        $me = $this->actingAsRole('librarian')->givePermissionTo('chat.use');
        $chat = app(ChatService::class);
        $one = $this->group($me, 'One');
        $two = $this->group($me, 'Two');
        $chat->sendGroup($one, $me->id, ['body' => 'message for the first']);
        $chat->sendGroup($two, $me->id, ['body' => 'message for the second']);

        $this->get(route('chat.groups.index'))->assertOk()
            ->assertSee('message for the first')->assertSee('message for the second');
    }

    public function test_every_chat_page_renders(): void
    {
        $me = $this->actingAsRole('admin');
        $other = User::create(['name' => 'Other', 'username' => 'other', 'password' => bcrypt('x'), 'is_active' => true]);
        $chat = app(ChatService::class);
        $chat->sendDirect($other->id, $me->id, ['body' => 'hi there']);
        $g = $this->group($me);
        $chat->sendGroup($g, $me->id, ['body' => 'welcome']);

        foreach ([
            route('chat.index'), route('chat.index', ['q' => 'Oth']),
            route('chat.show', $other), route('chat.older', [$other, 'before' => 99]),
            route('chat.contacts'),
            route('chat.groups.index'), route('chat.groups.index', ['trashed' => 1]),
            route('chat.groups.create'), route('chat.groups.edit', $g),
            route('chat.groups.show', $g), route('chat.groups.members', $g), route('chat.groups.older', [$g, 'before' => 99]),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
