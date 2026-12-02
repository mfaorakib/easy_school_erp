<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemReceive;
use Modules\Inventory\Models\ItemStore;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Services\InventoryService;
use RuntimeException;

/**
 * Stock-in. Ledger-like: a receive is never edited in quantity/price/date (that would silently
 * rewrite stock and the posted expense). Deleting one is a void — stock drops by its net
 * quantity (refused if that stock is already gone) and the auto-posted expense is voided;
 * Restore re-applies both. Corrections after the fact are "returns to supplier".
 */
class ReceiveController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public function __construct(private readonly InventoryService $inventory) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show', 'voucher']),
            new Middleware('permission:inventory.create', only: ['create', 'store']),
            new Middleware('permission:inventory.edit', only: ['edit', 'update', 'adjust']),
            new Middleware('permission:inventory.delete', only: ['destroy', 'restore', 'forceDestroy']),
        ];
    }

    protected function trashModel(): string
    {
        return ItemReceive::class;
    }

    protected function trashName(Model $model): string
    {
        return (string) ($model->voucher_no ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'item_id' => ['nullable', 'integer'],
        ]);

        $receives = $this->scopeTrash(ItemReceive::with(['item', 'store', 'supplier']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['voucher_no', 'note', 'item.name', 'supplier.name']))
            ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', (int) $request->input('item_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('received_on', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('received_on', '<=', $request->input('to')))
            ->orderByDesc('received_on')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::receive.index', [
            'receives' => $receives,
            'itemOptions' => Item::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(ItemReceive $receive)
    {
        $receive->load(['item', 'store', 'supplier', 'receiver']);

        return view('inventory::receive.show', compact('receive'));
    }

    public function create()
    {
        return view('inventory::receive.form', ['receive' => new ItemReceive(['received_on' => now()->toDateString()])] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id,deleted_at,NULL'],
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id,deleted_at,NULL'],
            // quantity is an unsigned int and unit_price decimal(12,2): unbounded, a typo reached the database out of range (a 500).
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            // A purchase can't be received in the future (it posts an expense on that date), nor decades ago.
            'received_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'received_on.before_or_equal' => __('a7.date_not_future'),
        ]);

        $receive = $this->inventory->receive($data);

        return redirect()->route('inventory.receive.index')->with('status', __('a7.receive_saved', ['voucher' => $receive->voucher_no]));
    }

    public function edit(ItemReceive $receive)
    {
        $receive->load(['item']);

        return view('inventory::receive.form', compact('receive') + $this->formData($receive));
    }

    /** Only the descriptive fields: quantity, price and date drive stock and the posted expense. */
    public function update(Request $request, ItemReceive $receive)
    {
        $data = $request->validate([
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id,deleted_at,NULL'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $receive->update($data);

        return redirect()->route('inventory.receive.index')->with('status', __('a7.updated', ['name' => $this->trashName($receive)]));
    }

    public function destroy(ItemReceive $receive)
    {
        $blocked = DB::transaction(function () use ($receive) {
            if ($why = $this->inventory->receiveDeleteBlocker($receive)) {
                return $why;
            }
            $receive->delete();

            return null;
        });

        if ($blocked) {
            return back()->with('error', $blocked);
        }

        return redirect()->route('inventory.receive.index')->with('status', __('a7.voided', ['name' => $this->trashName($receive)]));
    }

    public function voucher(ItemReceive $receive)
    {
        $receive->load(['item', 'store', 'supplier']);

        return view('inventory::receive.voucher', compact('receive'));
    }

    public function adjust(Request $request, ItemReceive $receive)
    {
        $data = $request->validate([
            'return_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->inventory->adjustReceive($receive, (int) $data['return_quantity'], $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('inventory.receive.show', $receive)->with('status', __('a7.return_recorded'));
    }

    private function formData(?ItemReceive $receive = null): array
    {
        return [
            'items' => Item::withStockSums()->where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn ($it) => [$it->id => $it->name.' ('.__('a7.in_stock', ['n' => $it->stock]).')']),
            'stores' => ItemStore::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $receive?->item_store_id))->orderBy('name')->pluck('name', 'id'),
            'suppliers' => Supplier::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $receive?->supplier_id))->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
