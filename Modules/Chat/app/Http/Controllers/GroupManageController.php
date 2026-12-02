<?php

namespace Modules\Chat\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Models\ChatGroupMember;
use Modules\Chat\Services\ChatService;

/**
 * Creating, editing, deleting (soft) and restoring groups, and managing who is in them.
 * Anyone with `chat.use` may start a group; changing or deleting one needs to be an
 * admin of THAT group (or a super-admin) - checked per request, not by permission.
 */
class GroupManageController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:chat.use'),
        ];
    }

    protected function trashModel(): string
    {
        return ChatGroup::class;
    }

    /** restore / force / bulk only ever reach groups the signed-in user administers. */
    protected function trashQuery(): Builder
    {
        $query = ChatGroup::query()->withTrashed();
        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereHas('members', fn ($m) => $m->where('user_id', $user->id)->where('role', ChatGroupMember::ROLE_ADMIN));
    }

    /** Forever-deleting a group also removes the files posted in it. */
    protected function beforeForceDelete(Model $model): void
    {
        $model->messages()->withTrashed()->whereNotNull('attachment_path')->pluck('attachment_path')
            ->each(fn ($path) => PrivateFile::delete($path));
    }

    // ------------------------------------------------------------ Create / edit

    public function create(Request $request, ChatService $chat)
    {
        return view('chat::groups.form', ['group' => new ChatGroup] + $this->formData($request, $chat));
    }

    public function store(Request $request, ChatService $chat)
    {
        $data = $request->validate($this->rules());

        // Only people the creator may contact can be put in (a teacher cannot add the whole school).
        $members = $this->allowedMembers($request, $chat, $data['members'] ?? []);

        $group = $chat->createGroup(
            collect($data)->only(['name', 'description', 'type', 'class_id', 'section_id', 'subject_id'])->all(),
            auth()->id(),
            $members
        );

        return redirect()->route('chat.groups.show', $group)->with('status', __('a9.group_created'));
    }

    public function edit(Request $request, ChatGroup $group, ChatService $chat)
    {
        $this->authorizeAdmin($group, $chat);

        return view('chat::groups.form', ['group' => $group] + $this->formData($request, $chat));
    }

    public function update(Request $request, ChatGroup $group, ChatService $chat)
    {
        $this->authorizeAdmin($group, $chat);

        $data = $request->validate(Arr::except($this->rules(), ['members', 'members.*']));

        $group->update($data);

        return redirect()->route('chat.groups.index')->with('status', __('a9.group_updated'));
    }

    public function destroy(ChatGroup $group, ChatService $chat)
    {
        $this->authorizeAdmin($group, $chat);

        $group->delete();

        return redirect()->route('chat.groups.index')->with('status', __('kit.trashed', ['name' => $group->name]));
    }

    // ----------------------------------------------------------------- Members

    public function members(Request $request, ChatGroup $group, ChatService $chat)
    {
        abort_unless($chat->isMember($group, auth()->id()), 403);

        $me = $chat->membership($group, auth()->id());
        $isAdmin = $me && $me->isAdmin();

        $members = $group->members()
            ->with('user.roles')
            ->whereHas('user')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['user.name', 'user.email']))
            ->orderByRaw("role = 'admin' desc")
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $candidates = $isAdmin
            ? $chat->contactsFor(auth()->user())
                ->whereNotIn('users.id', $group->members()->select('user_id'))
                ->orderBy('name')
                ->pluck('name', 'id')
            : collect();

        return view('chat::groups.members', compact('group', 'isAdmin', 'members', 'candidates'));
    }

    public function addMember(Request $request, ChatGroup $group, ChatService $chat)
    {
        abort_unless(optional($chat->membership($group, auth()->id()))->isAdmin(), 403);

        $request->validate([
            'user_id' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($chat) {
                if (! $chat->contactsFor(auth()->user())->whereKey($value)->exists()) {
                    $fail(__('a9.not_your_contact'));
                }
            }],
        ]);

        $chat->addMember($group, (int) $request->user_id);

        return redirect()->route('chat.groups.members', $group)->with('status', __('a9.member_added'));
    }

    public function setRole(Request $request, ChatGroup $group, User $user, ChatService $chat)
    {
        abort_unless(optional($chat->membership($group, auth()->id()))->isAdmin(), 403);

        $request->validate([
            'role' => ['required', 'in:admin,member'],
        ]);

        $chat->setRole($group, $user->id, $request->role);

        return redirect()->route('chat.groups.members', $group)->with('status', __('a9.role_updated'));
    }

    public function removeMember(ChatGroup $group, User $user, ChatService $chat)
    {
        abort_unless(optional($chat->membership($group, auth()->id()))->isAdmin(), 403);

        $chat->removeMember($group, $user->id);

        return redirect()->route('chat.groups.members', $group)->with('status', __('a9.member_removed'));
    }

    // ----------------------------------------------------------------- helpers

    /** Edit/delete a group: its admins and super-admins only. */
    private function authorizeAdmin(ChatGroup $group, ChatService $chat): void
    {
        $user = auth()->user();

        abort_unless(
            $user->isSuperAdmin() || optional($chat->membership($group, $user->id))->isAdmin(),
            403
        );
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'type' => ['required', 'in:open,admin_only'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'members' => ['nullable', 'array', 'max:1000'],
            'members.*' => ['integer', 'exists:users,id'],
        ];
    }

    /** @return list<int> */
    private function allowedMembers(Request $request, ChatService $chat, array $wanted): array
    {
        if ($wanted === []) {
            return [];
        }

        return $chat->contactsFor($request->user())->whereIn('users.id', $wanted)->pluck('users.id')->map(fn ($id) => (int) $id)->all();
    }

    private function formData(Request $request, ChatService $chat): array
    {
        $users = $chat->contactsFor($request->user())->with('roles')->orderBy('name')->get();

        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
            // "Name — role" so two people with the same name can be told apart.
            'people' => $users->mapWithKeys(fn ($u) => [$u->id => $u->name.($u->roles->isNotEmpty() ? ' — '.$u->roles->pluck('name')->implode(', ') : '')]),
        ];
    }
}
