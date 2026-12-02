<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Inventory\Models\ItemStore;

class ItemStoreController extends Controller implements HasMiddleware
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
        return ItemStore::class;
    }

    public function index(Request $request)
    {
        $stores = $this->scopeTrash(ItemStore::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::stores.index', compact('stores'));
    }

    public function show(ItemStore $store)
    {
        return view('inventory::stores.show', compact('store'));
    }

    public function create()
    {
        return view('inventory::stores.form', ['store' => new ItemStore(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $store = ItemStore::create($this->validated($request));

        return redirect()->route('inventory.stores.index')->with('status', __('a7.created', ['name' => $store->name]));
    }

    public function edit(ItemStore $store)
    {
        return view('inventory::stores.form', compact('store'));
    }

    public function update(Request $request, ItemStore $store)
    {
        $store->update($this->validated($request));

        return redirect()->route('inventory.stores.index')->with('status', __('a7.updated', ['name' => $store->name]));
    }

    public function destroy(ItemStore $store)
    {
        $store->delete();

        return redirect()->route('inventory.stores.index')->with('status', __('kit.trashed', ['name' => $store->name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
