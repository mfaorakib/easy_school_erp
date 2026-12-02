<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemCategory;

class ItemController extends Controller implements HasMiddleware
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
        return Item::class;
    }

    public function index(Request $request)
    {
        $items = $this->scopeTrash(Item::with('category')->withStockSums(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'unit', 'description', 'category.name']))
            ->when($request->filled('category_id'), fn ($q) => $q->where('item_category_id', (int) $request->input('category_id')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::items.index', [
            'items' => $items,
            'categories' => ItemCategory::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Item $item)
    {
        $item = Item::with('category')->withStockSums()->findOrFail($item->id);

        return view('inventory::items.show', compact('item'));
    }

    public function create()
    {
        return view('inventory::items.form', ['item' => new Item(['is_active' => true])] + $this->formData());
    }

    public function store(Request $request)
    {
        $item = Item::create($this->validated($request));

        return redirect()->route('inventory.items.index')->with('status', __('a7.created', ['name' => $item->name]));
    }

    public function edit(Item $item)
    {
        return view('inventory::items.form', ['item' => $item] + $this->formData($item));
    }

    public function update(Request $request, Item $item)
    {
        $item->update($this->validated($request));

        return redirect()->route('inventory.items.index')->with('status', __('a7.updated', ['name' => $item->name]));
    }

    public function destroy(Item $item)
    {
        $item->delete();

        return redirect()->route('inventory.items.index')->with('status', __('kit.trashed', ['name' => $item->name]));
    }

    /** Categories the item can be filed under: the active ones, plus the one it already has. */
    private function formData(?Item $item = null): array
    {
        return [
            'categories' => ItemCategory::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $item?->item_category_id))
                ->orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200',
                new UniqueScoped(Item::class, 'name', $request->route('item')?->id, __('a7.item_name_taken'))],
            'item_category_id' => ['nullable', Rule::exists('item_categories', 'id')->whereNull('deleted_at')],
            'unit' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
