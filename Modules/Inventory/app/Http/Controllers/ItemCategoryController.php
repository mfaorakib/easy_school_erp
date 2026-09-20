<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Inventory\Models\ItemCategory;

class ItemCategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show']),
            new Middleware('permission:inventory.create', only: ['create', 'store']),
            new Middleware('permission:inventory.edit', only: ['edit', 'update']),
            new Middleware('permission:inventory.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('inventory::categories.index', ['categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('inventory::categories.form', ['category' => new ItemCategory]);
    }

    public function store(Request $request)
    {
        ItemCategory::create($request->validate(['name' => ['required', 'string', 'max:150']]));

        return redirect()->route('inventory.categories.index')->with('status', 'Category created.');
    }

    public function edit(ItemCategory $category)
    {
        return view('inventory::categories.form', compact('category'));
    }

    public function update(Request $request, ItemCategory $category)
    {
        $category->update($request->validate(['name' => ['required', 'string', 'max:150']]));

        return redirect()->route('inventory.categories.index')->with('status', 'Category updated.');
    }

    public function destroy(ItemCategory $category)
    {
        $category->delete();

        return redirect()->route('inventory.categories.index')->with('status', 'Category deleted.');
    }
}
