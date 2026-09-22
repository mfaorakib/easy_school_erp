<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Chat\Models\ChatMessage;
use Modules\Chat\Services\ChatService;
use Tests\TestCase;

/**
 * A reply may only quote a message from the same two-party thread.
 *
 * Without that rule the reply id was accepted as given and the quoted text
 * rendered back to the sender, so any chat user could name a message id from
 * a conversation between two other people and read it — one message at a
 * time, all the way through the table.
 */
class ChatReplyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name): User
    {
        return User::query()->create([
            'name' => $name,
            'username' => strtolower($name),
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
    }

    public function test_a_reply_to_someone_elses_message_is_refused(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');
        $snooper = $this->user('Snooper');

        $chat = app(ChatService::class);

        $private = $chat->sendDirect($alice->id, $bob->id, ['body' => 'Confidential.']);

        $sent = $chat->sendDirect($snooper->id, $alice->id, [
            'body' => 'probe',
            'reply_to_id' => $private->id,
        ]);

        $this->assertNull(
            $sent->reply_to_id,
            'a foreign message id was stored, so its text would be quoted back to the sender'
        );
    }

    public function test_a_reply_within_the_thread_is_kept(): void
    {
        $alice = $this->user('Alice');
        $bob = $this->user('Bob');

        $chat = app(ChatService::class);

        $opening = $chat->sendDirect($alice->id, $bob->id, ['body' => 'Are you free?']);

        $reply = $chat->sendDirect($bob->id, $alice->id, [
            'body' => 'Yes.',
            'reply_to_id' => $opening->id,
        ]);

        $this->assertSame($opening->id, $reply->reply_to_id);
        $this->assertInstanceOf(ChatMessage::class, $reply->replyTo);
    }
}
