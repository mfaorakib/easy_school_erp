<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Foundation\Support\GuardsRestore;

/**
 * The shared shape of the small "named list" setups (student categories, student groups):
 * a name and an active flag, kept per academic year. B-4: the admission form's Student
 * Category dropdown was empty because there was no screen to create a category.
 */
abstract class LookupController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index', 'show']),
            new Middleware('permission:academic.create', only: ['create', 'store']),
            new Middleware('permission:academic.edit', only: ['edit', 'update']),
            new Middleware('permission:academic.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** Route name prefix, e.g. "academic.student-categories". */
    abstract protected function routeBase(): string;

    /** Lang key of the plural title, e.g. "a1.student_categories". */
    abstract protected function titleKey(): string;

    /** Is the record referenced by students (or anything else that would lose it)? */
    abstract protected function inUse(Model $model): bool;

    protected function trashModel(): string
    {
        return $this->modelClass();
    }

    private function find($id): Model
    {
        return ($this->modelClass())::query()->findOrFail($id);
    }

    private function viewData(array $extra = []): array
    {
        return $extra + ['routeBase' => $this->routeBase(), 'title' => __($this->titleKey())];
    }

    public function index(Request $request)
    {
        $items = $this->scopeTrash(($this->modelClass())::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::lookups.index', $this->viewData(['items' => $items]));
    }

    public function show($id)
    {
        return view('academiccore::lookups.show', $this->viewData(['item' => $this->find($id)]));
    }

    public function create()
    {
        return view('academiccore::lookups.form', $this->viewData(['item' => new ($this->modelClass())(['is_active' => true])]));
    }

    public function store(Request $request)
    {
        ($this->modelClass())::create($this->validated($request));

        return redirect()->route($this->routeBase().'.index')->with('status', __('a1.saved'));
    }

    public function edit($id)
    {
        return view('academiccore::lookups.form', $this->viewData(['item' => $this->find($id)]));
    }

    public function update(Request $request, $id)
    {
        $item = $this->find($id);
        $item->update($this->validated($request, $item));

        return redirect()->route($this->routeBase().'.index')->with('status', __('a1.saved'));
    }

    public function destroy($id)
    {
        $item = $this->find($id);

        if ($this->inUse($item)) {
            return back()->with('error', __('a1.lookup_in_use', ['name' => $item->name]));
        }

        $item->delete();

        return redirect()->route($this->routeBase().'.index')->with('status', __('kit.trashed', ['name' => $item->name]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            $this->refuse('in use');
        }

        $model->delete();
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            $this->refuse('in use');
        }
    }

    protected function restoreConflict(Model $model): ?string
    {
        return ($this->modelClass())::query()->where('name', $model->name)->whereKeyNot($model->id)->exists()
            ? __('a1.restore_name_taken', ['name' => $model->name])
            : null;
    }

    private function validated(Request $request, ?Model $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', new UniqueScoped($this->modelClass(), 'name', $item?->id, __('a1.lookup_name_taken'))],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
