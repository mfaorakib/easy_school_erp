<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Models\ChatGroupMessage;
use Modules\Chat\Models\ChatMessage;
use Modules\Chat\Services\ChatService;
use Tests\TestCase;

/**
 * D-1 (security): chat attachments used to sit on the PUBLIC disk, so /storage/chat/<name>
 * opened for anybody - no login, not a participant. They now live on the private disk and
 * are streamed by an authorised route: only the two people of a direct conversation, or the
 * members of a group, may fetch the file.
 */
class ChatAttachmentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function user(string $name, string $role = 'librarian', bool $chat = true): User
    {
        $user = User::query()->create([
            'name' => $name, 'username' => strtolower($name), 'password' => bcrypt('password'), 'is_active' => true,
        ]);
        $user->assignRole($role);
        $chat && $user->givePermissionTo('chat.use');

        return $user;
    }

    private function pdf(string $name = 'Minutes.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4 private minutes');
    }

    /** A direct message from $from to $to whose file is already stored on the private disk. */
    private function directFile(User $from, User $to, string $disk = 'local'): ChatMessage
    {
        $path = 'chat/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 private minutes');

        return app(ChatService::class)->sendDirect($from->id, $to->id, [
            'message_type' => 'file', 'attachment_path' => $path, 'attachment_name' => 'Minutes.pdf',
        ]);
    }

    private function groupFile(ChatGroup $group, User $sender, string $disk = 'local'): ChatGroupMessage
    {
        $path = 'chat/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 group minutes');

        return app(ChatService::class)->sendGroup($group, $sender->id, [
            'message_type' => 'file', 'attachment_path' => $path, 'attachment_name' => 'Group minutes.pdf',
        ]);
    }

    // ------------------------------------------------------------------ storing

    public function test_a_direct_attachment_is_stored_on_the_private_disk_never_the_public_one(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $this->actingAs($alice);

        $this->post(route('chat.send', $bob), ['attachment' => $this->pdf()])->assertSessionHasNoErrors();

        $message = ChatMessage::firstOrFail();
        $this->assertSame('Minutes.pdf', $message->attachment_name);

        Storage::disk('local')->assertExists($message->attachment_path);
        Storage::disk('public')->assertMissing($message->attachment_path);
        $this->assertStringContainsString('/chat/files/direct/', $message->attachmentUrl());
        $this->assertStringNotContainsString('/storage/', $message->attachmentUrl());

        // The conversation page links the authorised route, not a /storage URL.
        $this->get(route('chat.show', $bob))->assertOk()
            ->assertSee($message->attachmentUrl(), false)
            ->assertDontSee('/storage/chat/', false);
    }

    public function test_a_group_attachment_is_stored_on_the_private_disk_never_the_public_one(): void
    {
        $alice = $this->user('Alice');
        $group = app(ChatService::class)->createGroup(['name' => 'Staff', 'type' => 'open'], $alice->id);
        $this->actingAs($alice);

        $this->post(route('chat.groups.send', $group), ['attachment' => $this->pdf()])->assertSessionHasNoErrors();

        $message = ChatGroupMessage::firstOrFail();

        Storage::disk('local')->assertExists($message->attachment_path);
        Storage::disk('public')->assertMissing($message->attachment_path);
        $this->assertStringContainsString('/chat/files/group/', $message->attachmentUrl());

        $this->get(route('chat.groups.show', $group))->assertOk()
            ->assertSee($message->attachmentUrl(), false)
            ->assertDontSee('/storage/chat/', false);
    }

    // ------------------------------------------------------------------ direct: who may fetch

    public function test_only_the_two_people_of_a_conversation_get_the_file(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $snooper = $this->user('Snooper', 'teacher');
        $message = $this->directFile($alice, $bob);

        foreach ([$alice, $bob] as $participant) {
            $response = $this->actingAs($participant)->get(route('chat.files.direct', $message))->assertOk();
            $this->assertSame('%PDF-1.4 private minutes', $response->streamedContent());
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('Minutes.pdf', $response->headers->get('Content-Disposition'));
        }

        // Somebody who can chat, but is not in this conversation, learns nothing - not even that it exists.
        $this->actingAs($snooper)->get(route('chat.files.direct', $message))->assertNotFound();
        $this->actingAs($snooper)->get(route('chat.files.direct', $message->id + 999))->assertNotFound();
    }

    public function test_a_user_without_chat_access_and_a_guest_are_turned_away(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $outsider = $this->user('Outsider', 'librarian', chat: false);
        $message = $this->directFile($alice, $bob);

        $this->actingAs($outsider)->get(route('chat.files.direct', $message))->assertForbidden();

        auth()->logout();
        $this->get(route('chat.files.direct', $message))->assertRedirect('/login');
    }

    public function test_a_deleted_message_no_longer_serves_its_file(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $message = $this->directFile($alice, $bob);
        $message->delete();

        $this->actingAs($bob)->get(route('chat.files.direct', $message->id))->assertNotFound();
    }

    // ------------------------------------------------------------------ group: who may fetch

    public function test_only_members_of_a_group_get_its_file(): void
    {
        $alice = $this->user('Alice');
        $member = $this->user('Member');
        $outsider = $this->user('Outsider', 'teacher');
        $chat = app(ChatService::class);
        $group = $chat->createGroup(['name' => 'Staff', 'type' => 'open'], $alice->id, [$member->id]);
        $message = $this->groupFile($group, $alice);

        foreach ([$alice, $member] as $who) {
            $response = $this->actingAs($who)->get(route('chat.files.group', $message))->assertOk();
            $this->assertSame('%PDF-1.4 group minutes', $response->streamedContent());
        }

        $this->actingAs($outsider)->get(route('chat.files.group', $message))->assertNotFound();

        // A member who is removed loses the file with their membership.
        $chat->membership($group, $member->id)->delete();
        $this->actingAs($member)->get(route('chat.files.group', $message))->assertNotFound();
    }

    public function test_a_guest_cannot_fetch_a_group_file(): void
    {
        $alice = $this->user('Alice');
        $message = $this->groupFile(app(ChatService::class)->createGroup(['name' => 'Staff', 'type' => 'open'], $alice->id), $alice);

        $this->get(route('chat.files.group', $message))->assertRedirect('/login');
    }

    // ------------------------------------------------------------------ old uploads + clean-up

    public function test_a_file_not_yet_moved_off_the_public_disk_is_still_served_to_its_participants(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $snooper = $this->user('Snooper', 'teacher');
        $message = $this->directFile($alice, $bob, 'public');

        $this->actingAs($bob)->get(route('chat.files.direct', $message))->assertOk();
        $this->actingAs($snooper)->get(route('chat.files.direct', $message))->assertNotFound();
    }

    public function test_a_missing_file_is_a_404_not_an_error(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $message = $this->directFile($alice, $bob);
        Storage::disk('local')->delete($message->attachment_path);

        $this->actingAs($bob)->get(route('chat.files.direct', $message))->assertNotFound();
    }

    public function test_forever_deleting_a_group_removes_its_files_from_both_disks(): void
    {
        $alice = $this->user('Alice');
        $group = app(ChatService::class)->createGroup(['name' => 'Old', 'type' => 'open'], $alice->id);
        $private = $this->groupFile($group, $alice);
        $legacy = $this->groupFile($group, $alice, 'public');
        $group->delete();

        $this->actingAs($alice)->delete(route('chat.groups.force', $group->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($private->attachment_path);
        Storage::disk('public')->assertMissing($legacy->attachment_path);
    }

    // ------------------------------------------------------------------ data migration

    public function test_the_data_migration_moves_public_attachments_to_the_private_disk_and_can_be_rerun(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $direct = $this->directFile($alice, $bob, 'public');
        $group = app(ChatService::class)->createGroup(['name' => 'Staff', 'type' => 'open'], $alice->id);
        $grouped = $this->groupFile($group, $alice, 'public');

        $migration = require base_path('Modules/Chat/database/migrations/2026_12_01_910001_move_chat_attachments_to_private_disk.php');
        $migration->up();

        foreach ([$direct, $grouped] as $message) {
            Storage::disk('local')->assertExists($message->attachment_path);
            Storage::disk('public')->assertMissing($message->attachment_path);
        }
        $this->assertSame('%PDF-1.4 private minutes', Storage::disk('local')->get($direct->attachment_path));

        $migration->up(); // safe to run again
        Storage::disk('local')->assertExists($direct->attachment_path);

        $migration->down();
        Storage::disk('public')->assertExists($direct->attachment_path);
        Storage::disk('local')->assertMissing($direct->attachment_path);
    }
}
