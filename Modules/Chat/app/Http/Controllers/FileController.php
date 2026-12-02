<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Chat\Models\ChatGroupMessage;
use Modules\Chat\Models\ChatMessage;
use Modules\Chat\Services\ChatService;

/**
 * Streams a chat attachment to the people the conversation belongs to (QA item D-1).
 *
 * Attachments used to sit on the PUBLIC disk, so /storage/chat/<name> opened for
 * anyone who held the URL - no login, not a participant. They now live on the private
 * disk: a direct message's file goes only to its sender and recipient, a group
 * message's file only to the group's current members. Anyone else gets a 404 (not a
 * 403) so message ids cannot be probed to learn what exists.
 */
class FileController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:chat.use'),
        ];
    }

    public function direct(Request $request, ChatMessage $message)
    {
        $me = $request->user()->id;

        abort_unless(in_array($me, [$message->sender_id, $message->recipient_id], true), 404);

        return PrivateFile::response($message->attachment_path, $message->attachment_name);
    }

    public function group(Request $request, ChatGroupMessage $message, ChatService $chat)
    {
        $group = $message->group;

        abort_unless($group && $chat->isMember($group, $request->user()->id), 404);

        return PrivateFile::response($message->attachment_path, $message->attachment_name);
    }
}
