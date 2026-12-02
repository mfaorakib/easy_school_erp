<?php

namespace Modules\Access\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\RoleManagementService;
use Modules\Access\Support\PermissionRegistry;
use Spatie\Permission\Models\Role;

/**
 * Roles list / view / create / delete. (A role's permissions are edited in RolePermissionController.)
 *
 * No Trash tab here, on purpose: Spatie roles have no `deleted_at`, and a "trashed" role that still
 * granted its permissions to its users would be a security hole. So a role is deleted for good —
 * behind a strong confirmation — and only a CUSTOM role nobody holds can be deleted; the nine
 * built-in roles can never be removed.
 */
class RoleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:roles.view', only: ['index', 'show']),
            new Middleware('permission:roles.create', only: ['create', 'store']),
            new Middleware('permission:roles.delete', only: ['destroy']),
        ];
    }

    public function __construct(private readonly RoleManagementService $roles) {}

    public function index(Request $request)
    {
        $roles = Role::withCount(['users', 'permissions'])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->when($request->query('type') === 'system', fn ($q) => $q->whereIn('name', $this->systemNames()))
            ->when($request->query('type') === 'custom', fn ($q) => $q->whereNotIn('name', $this->systemNames()))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('access::roles.index', ['roles' => $roles, 'systemNames' => $this->systemNames()]);
    }

    public function show(Role $role)
    {
        $role->loadCount('users')->load('permissions');
        $held = $role->permissions->pluck('name')->flip();

        // Only the groups this role actually has something in, to keep the page short.
        $groups = collect(PermissionRegistry::all())
            ->map(fn ($perms) => collect($perms)->filter(fn ($d, $key) => $held->has($key))->all())
            ->filter();

        return view('access::roles.show', [
            'role' => $role,
            'groups' => $groups,
            'isSystem' => $this->roles->isSystemRole($role),
        ]);
    }

    public function create()
    {
        return view('access::roles.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*$/u', 'unique:roles,name'],
        ], [
            'name.regex' => __('a11.role_name_format'),
            'name.unique' => __('a11.role_name_taken'),
        ]);

        $role = $this->roles->createRole($data['name']);

        return redirect()->route('access.roles.edit', $role)->with('status', __('a11.role_created'));
    }

    public function destroy(Role $role)
    {
        try {
            $this->roles->deleteRole($role);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('access.roles.index')->with('status', __('a11.role_deleted', ['name' => $role->name]));
    }

    /** @return string[] */
    private function systemNames(): array
    {
        return array_map(fn ($r) => $r->value, \Modules\Access\Enums\Role::cases());
    }
}
