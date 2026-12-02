<?php

namespace Modules\Access\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Access\Rules\StrongPassword;
use Modules\Access\Services\RoleManagementService;
use Modules\Access\Support\AccessGuard;
use Modules\Access\Support\ActivityLogger;
use Spatie\Permission\Models\Role;

/**
 * User accounts: list / view / create / edit / activate-deactivate / delete / restore / force-delete,
 * plus two deliberately SEPARATE actions on their own permissions, role assignment and password reset.
 *
 * Security (QA PE-1) — enforced here on the server, never by hiding a button:
 *  - a super-admin account is invisible to, and untouchable by, anyone who is not a super admin
 *    (every record lookup goes through visibleUsers()/trashQuery(), so it is a 404 for them);
 *  - roles are handed out through RoleManagementService::assignRoles(), which refuses any role
 *    higher than the actor's own and the `super-admin` role for anyone but a super admin;
 *  - nobody may change their own roles, deactivate or delete themselves;
 *  - a password is changed only by the explicit reset action, never as a side effect of "edit".
 */
class UserController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        bulk as private manageBulk;
        restore as private manageRestore;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:users.view', only: ['index', 'show']),
            new Middleware('permission:users.create', only: ['create', 'store']),
            new Middleware('permission:users.edit|users.assign_role|users.reset_password', only: ['edit']),
            new Middleware('permission:users.edit', only: ['update', 'toggleStatus']),
            new Middleware('permission:users.assign_role', only: ['updateRoles']),
            new Middleware('permission:users.reset_password', only: ['resetPassword']),
            new Middleware('permission:users.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly RoleManagementService $roles) {}

    protected function trashModel(): string
    {
        return User::class;
    }

    /** Restore / force-delete / bulk look records up here, so a protected super admin simply is not found. */
    protected function trashQuery(): Builder
    {
        return $this->visibleUsers(User::query()->withTrashed());
    }

    /** Users the signed-in person is allowed to know about: super admins are only visible to super admins. */
    private function visibleUsers(Builder $query): Builder
    {
        return AccessGuard::isSuperAdmin(auth()->user())
            ? $query
            : $query->whereDoesntHave('roles', fn ($r) => $r->where('name', 'super-admin'));
    }

    /** Route-model binding for {user}, minus the accounts this person may not touch. */
    private function target(User $user): User
    {
        abort_unless(AccessGuard::canManageUser(auth()->user(), $user), 403, __('a11.super_admin_only'));

        return $user;
    }

    protected function trashName(Model $model): string
    {
        return (string) ($model->name ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $users = $this->scopeTrash($this->visibleUsers(User::query()->with('roles')), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'email', 'username', 'phone']))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $request->query('role'))))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('access::users.index', [
            'users' => $users,
            'roleOptions' => $this->roleLabels(Role::orderBy('name')->get()),
        ]);
    }

    public function show(User $user)
    {
        $user = $this->target($user)->load('roles');

        return view('access::users.show', compact('user'));
    }

    public function create(Request $request)
    {
        return view('access::users.form', [
            'user' => new User(['is_active' => true]),
            'roleOptions' => $this->assignableRoleLabels($request->user()),
            'heldRoles' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->detailRules() + [
            'password' => ['required', 'confirmed', new StrongPassword],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string'],
        ], $this->messages());

        // One transaction: a role the creator may not hand out refuses the whole request, so no half-made account is left behind.
        $user = DB::transaction(function () use ($request, $data) {
            $user = User::create(collect($data)->only(['name', 'username', 'email', 'phone', 'is_active', 'password'])->all() + ['is_active' => true]);
            ActivityLogger::log('user.created', 'Created user "'.$user->name.'".', $user);

            // Roles are optional here, and only applied by someone allowed to hand them out.
            if ($request->user()->can('users.assign_role') && ! empty($data['roles'])) {
                $this->roles->assignRoles($user, $data['roles'], $request->user());
            }

            return $user;
        });

        return redirect()->route('access.users.show', $user)->with('status', __('a11.user_created', ['name' => $user->name]));
    }

    public function edit(Request $request, User $user)
    {
        $user = $this->target($user)->load('roles');

        return view('access::users.form', [
            'user' => $user,
            'roleOptions' => $this->assignableRoleLabels($request->user()),
            'heldRoles' => $user->roles->pluck('name')->all(),
        ]);
    }

    /** Edit the details only. Roles and the password have their own actions. */
    public function update(Request $request, User $user): RedirectResponse
    {
        $user = $this->target($user);

        $data = $request->validate($this->detailRules($user), $this->messages());

        // Deactivating through the checkbox follows the same rule as the Deactivate button.
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $user->is_active) {
            $this->refuseSelf($user);
        }

        $user->update($data);
        ActivityLogger::log('user.updated', 'Updated user "'.$user->name.'".', $user);

        return redirect()->route('access.users.show', $user)->with('status', __('a11.user_updated', ['name' => $user->name]));
    }

    /** Role assignment — its own action, on its own permission. */
    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $user = $this->target($user);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['roles' => __('a11.cannot_change_own_roles')]);
        }

        $data = $request->validate(['roles' => ['nullable', 'array'], 'roles.*' => ['string']]);
        $this->roles->assignRoles($user, $data['roles'] ?? [], $request->user());

        return redirect()->route('access.users.edit', $user)->with('status', __('a11.roles_updated', ['name' => $user->name]));
    }

    /** Reset somebody else's password — never a side effect of editing the account. */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $user = $this->target($user);

        if ($user->is($request->user())) {
            return back()->with('error', __('a11.use_profile_password'));
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', new StrongPassword($user)],
        ], $this->messages());

        // A new password also ends every session and "remember me" the account already has
        // (the session guard compares the password hash on each request).
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        ActivityLogger::log('user.password_reset', 'Reset the password of user "'.$user->name.'".', $user);

        return back()->with('status', __('a11.password_reset_done', ['name' => $user->name]));
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $user = $this->target($user);

        if ($user->is_active) {
            $this->refuseSelf($user);
        }

        $user->update(['is_active' => ! $user->is_active]);
        ActivityLogger::log($user->is_active ? 'user.activated' : 'user.deactivated', ($user->is_active ? 'Activated' : 'Deactivated').' user "'.$user->name.'".', $user);

        return back()->with('status', __($user->is_active ? 'a11.user_activated' : 'a11.user_deactivated', ['name' => $user->name]));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $user = $this->target($user);

        if ($user->is($request->user())) {
            return back()->with('error', __('a11.cannot_delete_self'));
        }

        $user->delete();
        ActivityLogger::log('user.deleted', 'Moved user "'.$user->name.'" to the trash.', $user);

        return redirect()->route('access.users.index')->with('status', __('kit.trashed', ['name' => $user->name]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $user = $this->trashQuery()->findOrFail($id);
        $wasTrashed = $user->trashed();
        $response = $this->manageRestore($request, $id);

        if ($wasTrashed) {
            ActivityLogger::log('user.restored', 'Restored user "'.$user->name.'" from the trash.', $user);
        }

        return $response;
    }

    /** The single delete refuses to remove yourself, so the bulk one must too. */
    public function bulk(Request $request): RedirectResponse
    {
        if ($request->input('action') === 'delete' && is_array($request->input('ids'))) {
            $mine = (string) $request->user()->getKey();
            $ids = array_values(array_filter($request->input('ids'), fn ($id) => (string) $id !== $mine));
            $skippedSelf = count($request->input('ids')) - count($ids);

            if ($skippedSelf > 0 && $ids === []) {
                return back()->with('error', __('a11.cannot_delete_self'));
            }

            $request->merge(['ids' => $ids]);
            $response = $this->manageBulk($request);

            return $skippedSelf > 0 ? $response->with('error', __('a11.cannot_delete_self')) : $response;
        }

        return $this->manageBulk($request);
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($model->photo) {
            Storage::disk('public')->delete($model->photo);
        }

        ActivityLogger::log('user.force_deleted', 'Permanently deleted user "'.$model->name.'".', $model);
    }

    private function refuseSelf(User $user): void
    {
        if ($user->is(auth()->user())) {
            throw ValidationException::withMessages(['is_active' => __('a11.cannot_deactivate_self')]);
        }
    }

    /** @return array<string,mixed> */
    private function detailRules(?User $user = null): array
    {
        // Unique rules also count trashed users, so the message tells people to look in the Trash.
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:60', 'required_without_all:email,phone', 'regex:/^(?=.*[A-Za-z])[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['nullable', 'email', 'max:255', 'required_without_all:username,phone', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'bail', 'required_without_all:username,email', new PhoneNumber, Rule::unique('users', 'phone')->ignore($user?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    private function messages(): array
    {
        return [
            'username.unique' => __('a11.taken'),
            'email.unique' => __('a11.taken'),
            'phone.unique' => __('a11.taken'),
            'username.regex' => __('a11.username_format'),
            'username.required_without_all' => __('a11.need_identifier'),
            'email.required_without_all' => __('a11.need_identifier'),
            'phone.required_without_all' => __('a11.need_identifier'),
            'password.confirmed' => __('a11.password_confirmed'),
        ];
    }

    /** @return array<string,string> role name => label, for the filter / checkboxes */
    private function roleLabels($roles): array
    {
        return collect($roles)->mapWithKeys(fn (Role $r) => [$r->name => ucwords(str_replace('-', ' ', $r->name))])->all();
    }

    private function assignableRoleLabels(User $actor): array
    {
        return $this->roleLabels(AccessGuard::assignableRoles($actor));
    }
}
