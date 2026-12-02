<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Support\PaymentChannel;

class FeeGroupController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['index', 'show']),
            new Middleware('permission:fees.masters.create', only: ['create', 'store']),
            new Middleware('permission:fees.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:fees.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return FeeGroup::class;
    }

    public function index(Request $request)
    {
        $groups = $this->scopeTrash(FeeGroup::query()->withCount('masters'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'description']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::groups.index', compact('groups'));
    }

    public function show(FeeGroup $group)
    {
        $group->loadCount('masters');

        return view('fees::groups.show', compact('group'));
    }

    public function create()
    {
        return view('fees::groups.form', ['group' => new FeeGroup]);
    }

    public function store(Request $request)
    {
        FeeGroup::create($this->validated($request));

        return redirect()->route('fees.groups.index')->with('status', 'Fee group created.');
    }

    public function edit(FeeGroup $group)
    {
        return view('fees::groups.form', compact('group'));
    }

    public function update(Request $request, FeeGroup $group)
    {
        $group->update($this->validated($request, $group));

        return redirect()->route('fees.groups.index')->with('status', 'Fee group updated.');
    }

    public function destroy(FeeGroup $group)
    {
        if ($group->masters()->allYears()->exists()) {
            return back()->with('error', __('a4.group_has_fees', ['name' => $group->name]));
        }

        $group->delete();

        return redirect()->route('fees.groups.index')->with('status', __('kit.trashed', ['name' => $group->name]));
    }

    /** Bulk delete keeps the same rule as a single delete (none here yet beyond the soft delete). */
    protected function bulkDelete(Model $model): void
    {
        if ($model->masters()->allYears()->exists()) {
            throw PaymentChannel::inUse('group has fee structure rows'); // counted as skipped
        }

        $model->delete();
    }

    /** fee_masters (and through them assignments + payments) cascade-delete with a group, so a trashed group that still has fees must never be force-deleted. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->masters()->allYears()->withTrashed()->exists()) {
            throw PaymentChannel::inUse('group has fee structure rows');
        }
    }

    /** `$group` is the row being edited, so its own name doesn't clash with itself. */
    private function validated(Request $request, ?FeeGroup $group = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('fee_groups', 'name')->ignore($group?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
