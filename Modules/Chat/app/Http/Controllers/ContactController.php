<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Chat\Services\ChatService;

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
        $search = $request->input('q');

        $users = User::where('id', '!=', auth()->id())
            ->where('is_active', true)
            // The name/email alternatives must be grouped: an ungrouped orWhere
            // binds looser than the guards above it, so the query became
            // "(id != me AND is_active AND name LIKE ?) OR email LIKE ?" and a
            // search matching an email returned deactivated accounts, and the
            // searcher themselves, as contacts they could open a thread with.
            ->when($search, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%' . $search . '%')
                ->orWhere('email', 'like', '%' . $search . '%')))
            ->orderBy('name')
            ->get();

        $blockedIds = $chat->blockedByMe(auth()->id());

        return view('chat::contacts', compact('users', 'blockedIds', 'search'));
    }

    public function block(User $user, ChatService $chat)
    {
        $chat->block(auth()->id(), $user->id);

        return redirect()->route('chat.contacts')->with('status', 'User blocked.');
    }

    public function unblock(User $user, ChatService $chat)
    {
        $chat->unblock(auth()->id(), $user->id);

        return redirect()->route('chat.contacts')->with('status', 'User unblocked.');
    }
}
