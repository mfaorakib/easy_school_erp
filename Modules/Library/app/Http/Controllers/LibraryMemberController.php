<?php

namespace Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Enums\Role;
use Modules\Library\Models\LibraryMember;

class LibraryMemberController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index']),
            new Middleware('permission:library.create', only: ['store']),
            new Middleware('permission:library.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $memberUserIds = LibraryMember::pluck('user_id');

        return view('library::members.index', [
            'members' => LibraryMember::with('user')->latest()->paginate(20),
            'users' => User::where('is_active', true)->whereNotIn('id', $memberUserIds)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id', 'unique:library_members,user_id'],
        ]);

        $user = User::findOrFail($data['user_id']);
        $type = $user->hasRole(Role::Student->value) ? 'student' : 'staff';

        $member = LibraryMember::create([
            'user_id' => $user->id,
            'type' => $type,
            'joined_on' => now()->toDateString(),
            'is_active' => true,
        ]);
        $member->update(['member_no' => 'LM-'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT)]);

        return redirect()->route('library.members.index')->with('status', 'Member added.');
    }

    public function destroy(LibraryMember $member)
    {
        // Same reason as BookController::destroy(): a member holding books
        // cannot simply disappear, or those loans lose their borrower.
        $out = $member->openIssues()->count();
        if ($out > 0) {
            return redirect()->route('library.members.index')
                ->with('error', "This member still has {$out} book".($out === 1 ? '' : 's').' to return, so they cannot be removed yet.');
        }

        $member->delete();

        return redirect()->route('library.members.index')->with('status', 'Member removed.');
    }
}
