<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Services\ChatService;

class GroupChatController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:chat.use'),
        ];
    }

    public function index(ChatService $chat)
    {
        $groups = $chat->userGroups(auth()->id());

        return view('chat::groups.index', compact('groups'));
    }

    public function show(ChatGroup $group, ChatService $chat)
    {
        $me = auth()->id();

        abort_unless($chat->isMember($group, $me), 403);

        $chat->markGroupRead($group, $me);

        ['messages' => $messages, 'hasMore' => $hasMore] = $chat->groupMessages($group);
        $canPost = $chat->canPost($group, $me);
        $groups = $chat->userGroups($me);

        return view('chat::groups.show', compact('group', 'messages', 'hasMore', 'canPost', 'groups'));
    }

    /** Older messages page, fetched via "Load older messages" (AJAX, returns just the message-list HTML). */
    public function older(ChatGroup $group, Request $request, ChatService $chat)
    {
        abort_unless($chat->isMember($group, auth()->id()), 403);

        $beforeId = $request->integer('before');
        ['messages' => $messages, 'hasMore' => $hasMore] = $chat->groupMessages($group, $beforeId ?: null);

        return view('chat::partials.group-messages', compact('messages', 'hasMore', 'group'));
    }

    public function send(Request $request, ChatGroup $group, ChatService $chat)
    {
        $request->validate([
            'body'       => ['required_without:attachment', 'nullable', 'string'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip'],
        ]);

        $data = [
            'body'         => $request->input('body'),
            'message_type' => 'text',
        ];

        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')->store('chat', 'public');
            $data['message_type'] = 'file';
            $data['attachment_path'] = $path;
            $data['attachment_name'] = $request->file('attachment')->getClientOriginalName();
        }

        $chat->sendGroup($group, auth()->id(), $data);

        return redirect()->route('chat.groups.show', $group);
    }
}
