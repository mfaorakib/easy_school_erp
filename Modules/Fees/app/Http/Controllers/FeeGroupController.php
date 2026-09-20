<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Fees\Models\FeeGroup;

class FeeGroupController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['index']),
            new Middleware('permission:fees.masters.create', only: ['create', 'store']),
            new Middleware('permission:fees.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:fees.masters.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('fees::groups.index', ['groups' => FeeGroup::orderBy('name')->get()]);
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
        $group->delete();

        return redirect()->route('fees.groups.index')->with('status', 'Fee group deleted.');
    }

    /** `$group` is the row being edited, so its own name doesn't clash with itself. */
    private function validated(Request $request, ?FeeGroup $group = null): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:150', Rule::unique('fee_groups', 'name')->ignore($group?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
