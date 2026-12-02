<?php

namespace Modules\Library\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Access\Enums\Role;
use Modules\Library\Models\LibraryMember;

class LibraryMemberController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index', 'show']),
            new Middleware('permission:library.create', only: ['create', 'store']),
            new Middleware('permission:library.edit', only: ['edit', 'update']),
            new Middleware('permission:library.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return LibraryMember::class;
    }

    protected function trashName(Model $model): string
    {
        return (string) ($model->user?->name ?: $model->member_no ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $members = $this->scopeTrash(LibraryMember::with('user')->withCount('openIssues'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['member_no', 'user.name', 'user.username', 'user.email']))
            ->when(in_array($request->input('type'), ['student', 'staff'], true), fn ($q) => $q->where('type', $request->input('type')))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('library::members.index', compact('members'));
    }

    public function show(LibraryMember $member)
    {
        $member->load('user');

        return view('library::members.show', [
            'member' => $member,
            'loans' => $member->issues()->with('book')->latest('issue_date')->latest('id')->paginate(10)->withQueryString(),
        ]);
    }

    /** The "add member" page (this used to be an inline form on the list, so /library/members/create was a 404). */
    public function create()
    {
        return view('library::members.form', [
            'member' => new LibraryMember(['is_active' => true]),
            'users' => $this->candidateUsers(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id', Rule::unique('library_members', 'user_id')],
        ], [
            'user_id.unique' => __('a7.member_exists'),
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

        return redirect()->route('library.members.index')->with('status', __('a7.member_added', ['name' => $user->name]));
    }

    public function edit(LibraryMember $member)
    {
        $member->load('user');

        return view('library::members.form', ['member' => $member, 'users' => collect()]);
    }

    public function update(Request $request, LibraryMember $member)
    {
        $data = $request->validate([
            'type' => ['required', 'in:student,staff'],
            'joined_on' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        $member->update($data);

        return redirect()->route('library.members.index')->with('status', __('a7.updated', ['name' => $this->trashName($member)]));
    }

    public function destroy(LibraryMember $member)
    {
        // Same reason as BookController::destroy(): a member holding books
        // cannot simply disappear, or those loans lose their borrower.
        if ($message = $this->holdingMessage($member)) {
            return redirect()->route('library.members.index')->with('error', $message);
        }

        $member->delete();

        return redirect()->route('library.members.index')->with('status', __('kit.trashed', ['name' => $this->trashName($member)]));
    }

    /** Same guard as destroy(): a member still holding books stays. */
    protected function bulkDelete(Model $model): void
    {
        if ($message = $this->holdingMessage($model)) {
            throw ValidationException::withMessages(['ids' => $message]);
        }

        $model->delete();
    }

    private function holdingMessage(LibraryMember $member): ?string
    {
        $out = $member->openIssues()->count();

        return $out > 0
            ? "This member still has {$out} book".($out === 1 ? '' : 's').' to return, so they cannot be removed yet.'
            : null;
    }

    /** Active users who are not members yet (a trashed membership counts: restore it from the Trash instead). */
    private function candidateUsers()
    {
        return User::where('is_active', true)
            ->whereNotIn('id', LibraryMember::withTrashed()->select('user_id'))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.($u->email ?? $u->username).')']);
    }
}
