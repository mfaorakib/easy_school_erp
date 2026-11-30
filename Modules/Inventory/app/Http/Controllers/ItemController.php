<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemCategory;

class ItemController extends Controller implements HasMiddleware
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

    public function index(Request $request)
    {
        $items = Item::with('category')->withStockSums()
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('inventory::items.index', ['items' => $items]);
    }

    public function create()
    {
        return view('inventory::items.form', ['item' => new Item, 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        Item::create($this->validated($request));

        return redirect()->route('inventory.items.index')->with('status', 'Item added.');
    }

    public function edit(Item $item)
    {
        return view('inventory::items.form', ['item' => $item, 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function update(Request $request, Item $item)
    {
        $item->update($this->validated($request));

        return redirect()->route('inventory.items.index')->with('status', 'Item updated.');
    }

    public function destroy(Item $item)
    {
        $item->delete();

        return redirect()->route('inventory.items.index')->with('status', 'Item deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200',
                new UniqueScoped(Item::class, 'name', $request->route('item')?->id, 'An item with this name already exists.')],
            'item_category_id' => ['nullable', 'exists:item_categories,id'],
            'unit' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
