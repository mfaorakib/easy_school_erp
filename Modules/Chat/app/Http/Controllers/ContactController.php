<?php

namespace Modules\Chat\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Chat\Services\ChatService;
use Spatie\Permission\Models\Role;

class ContactController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:chat.use'),
        ];
    }

    public function index(Request $request, ChatService $chat)
    {
        $me = $request->user();
        $blockedIds = $chat->blockedByMe($me->id);

        // contactsFor(): active users other than me - and, for a teacher, only the students
        // and parents of their own classes (CH-1). The name/email alternatives are grouped
        // inside TableQuery::search, so a search matching an email can never return a
        // deactivated account or the searcher themselves.
        $users = $chat->contactsFor($me)
            ->with('roles')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'email']))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $request->query('role'))))
            ->when($request->query('blocked') === '1', fn ($q) => $q->whereIn('users.id', $blockedIds ?: [0]))
            ->orderBy('users.name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('chat::contacts', [
            'users' => $users,
            'blockedIds' => $blockedIds,
            'roles' => Role::query()->orderBy('name')->pluck('name', 'name')
                ->map(fn ($name) => ucfirst(str_replace(['-', '_'], ' ', $name))),
        ]);
    }

    public function block(User $user, ChatService $chat)
    {
        $chat->block(auth()->id(), $user->id);

        return redirect()->route('chat.contacts')->with('status', __('a9.user_blocked'));
    }

    public function unblock(User $user, ChatService $chat)
    {
        $chat->unblock(auth()->id(), $user->id);

        return redirect()->route('chat.contacts')->with('status', __('a9.user_unblocked'));
    }
}
