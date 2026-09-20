<?php

namespace Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Asset\Models\AssetCategory;

class AssetCategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.masters.view', only: ['index']),
            new Middleware('permission:assets.masters.create', only: ['create', 'store']),
            new Middleware('permission:assets.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:assets.masters.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('asset::categories.index', ['categories' => AssetCategory::withCount('assets')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('asset::categories.form', ['category' => new AssetCategory]);
    }

    public function store(Request $request)
    {
        AssetCategory::create($this->validated($request));

        return redirect()->route('assets.categories.index')->with('status', 'Category created.');
    }

    public function edit(AssetCategory $category)
    {
        return view('asset::categories.form', compact('category'));
    }

    public function update(Request $request, AssetCategory $category)
    {
        $category->update($this->validated($request));

        return redirect()->route('assets.categories.index')->with('status', 'Category updated.');
    }

    public function destroy(AssetCategory $category)
    {
        abort_if($category->assets()->exists(), 422, 'Cannot delete a category that has assets assigned to it.');

        $category->delete();

        return redirect()->route('assets.categories.index')->with('status', 'Category deleted.');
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
