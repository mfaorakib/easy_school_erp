<?php

namespace Modules\Asset\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Models\AssetCategory;

class AssetCategoryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.masters.view', only: ['index', 'show']),
            new Middleware('permission:assets.masters.create', only: ['create', 'store']),
            new Middleware('permission:assets.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:assets.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return AssetCategory::class;
    }

    public function index(Request $request)
    {
        $categories = $this->scopeTrash(AssetCategory::query()->withCount('assets'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('asset::categories.index', compact('categories'));
    }

    public function show(AssetCategory $category)
    {
        $category->loadCount('assets');

        return view('asset::categories.show', compact('category'));
    }

    public function create()
    {
        return view('asset::categories.form', ['category' => new AssetCategory(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $category = AssetCategory::create($this->validated($request));

        return redirect()->route('assets.categories.index')->with('status', __('a7.created', ['name' => $category->name]));
    }

    public function edit(AssetCategory $category)
    {
        return view('asset::categories.form', compact('category'));
    }

    public function update(Request $request, AssetCategory $category)
    {
        $category->update($this->validated($request));

        return redirect()->route('assets.categories.index')->with('status', __('a7.updated', ['name' => $category->name]));
    }

    public function destroy(AssetCategory $category)
    {
        if ($category->assets()->exists()) {
            return back()->with('error', __('a7.category_has_assets', ['name' => $category->name]));
        }

        $category->delete();

        return redirect()->route('assets.categories.index')->with('status', __('kit.trashed', ['name' => $category->name]));
    }

    /** Same rule as destroy(): a category that still has assets stays. */
    protected function bulkDelete(Model $model): void
    {
        if ($model->assets()->exists()) {
            throw ValidationException::withMessages(['ids' => __('a7.category_has_assets', ['name' => $model->name])]);
        }

        $model->delete();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
