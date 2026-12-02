<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Inventory\Models\Supplier;

class SupplierController extends Controller implements HasMiddleware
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
        return Supplier::class;
    }

    public function index(Request $request)
    {
        $suppliers = $this->scopeTrash(Supplier::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'phone', 'email', 'contact_person']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::suppliers.index', compact('suppliers'));
    }

    public function show(Supplier $supplier)
    {
        return view('inventory::suppliers.show', compact('supplier'));
    }

    public function create()
    {
        return view('inventory::suppliers.form', ['supplier' => new Supplier(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('inventory.suppliers.index')->with('status', __('a7.created', ['name' => $supplier->name]));
    }

    public function edit(Supplier $supplier)
    {
        return view('inventory::suppliers.form', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request));

        return redirect()->route('inventory.suppliers.index')->with('status', __('a7.updated', ['name' => $supplier->name]));
    }

    public function destroy(Supplier $supplier)
    {
        $supplier->delete();

        return redirect()->route('inventory.suppliers.index')->with('status', __('kit.trashed', ['name' => $supplier->name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
