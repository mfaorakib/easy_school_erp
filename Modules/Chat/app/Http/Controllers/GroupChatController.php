<?php

namespace Modules\Chat\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Models\ChatGroupMember;
use Modules\Chat\Services\ChatService;

class GroupChatController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:chat.use'),
        ];
    }

    /** My groups, newest activity first - with an Active | Trash tab for the groups I administer. */
    public function index(Request $request, ChatService $chat)
    {
        $me = $request->user();
        $trashed = $request->boolean('trashed');

        $groups = ChatGroup::query()
            ->withCount('members')
            ->withMax('messages as last_message_id', 'id')
            ->when(
                $trashed,
                // The trash only holds groups I may bring back: the ones I am an admin of.
                fn ($q) => $q->onlyTrashed()->whereHas('members', fn ($m) => $m->where('user_id', $me->id)->where('role', ChatGroupMember::ROLE_ADMIN)),
                fn ($q) => $q->whereHas('members', fn ($m) => $m->where('user_id', $me->id)),
            )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'description']))
            ->orderByDesc('last_message_id')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('chat::groups.index', [
            'groups' => $groups,
            'activity' => $chat->withActivity($groups->getCollection(), $me->id)->keyBy(fn ($row) => $row['group']->id),
            'adminOf' => ChatGroupMember::query()->where('user_id', $me->id)->where('role', ChatGroupMember::ROLE_ADMIN)->pluck('group_id')->all(),
        ]);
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
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip'],
        ]);

        $data = [
            'body' => $request->input('body'),
            'message_type' => 'text',
        ];

        if ($request->hasFile('attachment')) {
            $path = PrivateFile::store($request->file('attachment'), 'chat'); // private disk, streamed by chat.files.group
            $data['message_type'] = 'file';
            $data['attachment_path'] = $path;
            $data['attachment_name'] = $request->file('attachment')->getClientOriginalName();
        }

        $chat->sendGroup($group, auth()->id(), $data);

        return redirect()->route('chat.groups.show', $group);
    }
}
