<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Inventory\Models\ItemCategory;

class ItemCategoryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show']),
            new Middleware('permission:inventory.create', only: ['create', 'store']),
            new Middleware('permission:inventory.edit', only: ['edit', 'update']),
            new Middleware('permission:inventory.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ItemCategory::class;
    }

    public function index(Request $request)
    {
        $categories = $this->scopeTrash(ItemCategory::query()->withCount('items'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::categories.index', compact('categories'));
    }

    public function show(ItemCategory $category)
    {
        $category->loadCount('items');

        return view('inventory::categories.show', compact('category'));
    }

    public function create()
    {
        return view('inventory::categories.form', ['category' => new ItemCategory(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $category = ItemCategory::create($this->validated($request));

        return redirect()->route('inventory.categories.index')->with('status', __('a7.created', ['name' => $category->name]));
    }

    public function edit(ItemCategory $category)
    {
        return view('inventory::categories.form', compact('category'));
    }

    public function update(Request $request, ItemCategory $category)
    {
        $category->update($this->validated($request));

        return redirect()->route('inventory.categories.index')->with('status', __('a7.updated', ['name' => $category->name]));
    }

    public function destroy(ItemCategory $category)
    {
        $category->delete();

        return redirect()->route('inventory.categories.index')->with('status', __('kit.trashed', ['name' => $category->name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
