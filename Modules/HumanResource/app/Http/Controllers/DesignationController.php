<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;

class DesignationController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view', only: ['index', 'show']),
            new Middleware('permission:hr.create', only: ['create', 'store']),
            new Middleware('permission:hr.edit', only: ['edit', 'update']),
            new Middleware('permission:hr.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Designation::class;
    }

    public function index(Request $request)
    {
        $designations = $this->scopeTrash(Designation::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title']))
            ->orderBy('title')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // One query for the whole page instead of one per row.
        $staffCounts = Staff::withTrashed()
            ->whereIn('designation_id', $designations->pluck('id'))
            ->selectRaw('designation_id, COUNT(*) as c')->groupBy('designation_id')
            ->pluck('c', 'designation_id');

        return view('humanresource::designations.index', compact('designations', 'staffCounts'));
    }

    public function show(Designation $designation)
    {
        $staffCount = Staff::withTrashed()->where('designation_id', $designation->id)->count();

        return view('humanresource::designations.show', compact('designation', 'staffCount'));
    }

    public function create()
    {
        return view('humanresource::designations.form', ['designation' => new Designation(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        Designation::create($this->validated($request));

        return redirect()->route('hr.designations.index')->with('status', __('a2.designation_saved'));
    }

    public function edit(Designation $designation)
    {
        return view('humanresource::designations.form', compact('designation'));
    }

    public function update(Request $request, Designation $designation)
    {
        $designation->update($this->validated($request, $designation));

        return redirect()->route('hr.designations.index')->with('status', __('a2.designation_saved'));
    }

    public function destroy(Designation $designation)
    {
        if ($this->inUse($designation)) {
            return back()->with('error', __('a2.designation_in_use', ['name' => $designation->title]));
        }

        $designation->delete();

        return back()->with('status', __('kit.trashed', ['name' => $designation->title]));
    }

    /** Same guard as destroy(): a designation staff still hold can't be removed from under them. */
    protected function bulkDelete(Model $model): void
    {
        if (! $this->inUse($model)) {
            $model->delete();
        }
    }

    private function inUse(Designation $designation): bool
    {
        return Staff::where('designation_id', $designation->id)->exists();
    }

    private function validated(Request $request, ?Designation $designation = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150', Rule::unique('designations', 'title')->ignore($designation?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], ['title.unique' => __('a2.name_taken')]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
