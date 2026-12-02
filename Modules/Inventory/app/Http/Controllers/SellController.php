<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemSell;
use Modules\Inventory\Models\ItemStore;
use Modules\Inventory\Services\InventoryService;
use RuntimeException;

/**
 * Stock-out by sale. Ledger-like: quantity, price and date are never edited. Deleting a sale is
 * a void — its (net) quantity returns to stock and the auto-posted income is voided; Restore
 * re-applies both (refused if the stock is no longer there). Corrections are "returns".
 */
class SellController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    public function __construct(private readonly InventoryService $inventory) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show', 'voucher']),
            new Middleware('permission:inventory.sell', only: ['create', 'store', 'adjust']),
            new Middleware('permission:inventory.edit', only: ['edit', 'update']),
            new Middleware('permission:inventory.delete', only: ['destroy', 'restore', 'forceDestroy']),
        ];
    }

    protected function trashModel(): string
    {
        return ItemSell::class;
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

        $sells = $this->scopeTrash(ItemSell::with(['item', 'soldTo']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['voucher_no', 'buyer_name', 'buyer_contact', 'note', 'item.name', 'soldTo.name']))
            ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', (int) $request->input('item_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sold_on', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sold_on', '<=', $request->input('to')))
            ->orderByDesc('sold_on')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::sell.index', [
            'sells' => $sells,
            'itemOptions' => Item::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(ItemSell $sell)
    {
        $sell->load(['item', 'store', 'soldTo', 'seller']);

        return view('inventory::sell.show', compact('sell'));
    }

    public function create()
    {
        return view('inventory::sell.form', ['sell' => new ItemSell(['sold_on' => now()->toDateString()])] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id,deleted_at,NULL'],
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'sold_to' => ['nullable', 'integer', 'exists:users,id'],
            'buyer_name' => ['nullable', 'string', 'max:150'],
            'buyer_contact' => ['nullable', 'string', 'max:40', new PhoneNumber],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            // A sale at 0 posts no income at all (and a blank price silently meant 0), so a price is required.
            'unit_price' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            // A sale on a future date would post income on that date.
            'sold_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'sold_on.before_or_equal' => __('a7.date_not_future'),
            'unit_price.min' => __('a7.price_required'),
            'unit_price.required' => __('a7.price_required'),
        ]);

        try {
            $sell = $this->inventory->sell($data);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('inventory.sell.index')->with('status', __('a7.sell_saved', ['voucher' => $sell->voucher_no]));
    }

    public function edit(ItemSell $sell)
    {
        $sell->load('item');

        return view('inventory::sell.form', compact('sell') + $this->formData($sell));
    }

    /** Buyer details and the note — the quantity, price and date are the ledger. */
    public function update(Request $request, ItemSell $sell)
    {
        $data = $request->validate([
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'sold_to' => ['nullable', 'integer', 'exists:users,id'],
            'buyer_name' => ['nullable', 'string', 'max:150'],
            'buyer_contact' => ['nullable', 'string', 'max:40', new PhoneNumber],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $sell->update($data);

        return redirect()->route('inventory.sell.index')->with('status', __('a7.updated', ['name' => $this->trashName($sell)]));
    }

    public function destroy(ItemSell $sell)
    {
        $sell->delete();

        return redirect()->route('inventory.sell.index')->with('status', __('a7.voided', ['name' => $this->trashName($sell)]));
    }

    /** Restoring a sale takes stock out again: check and write under the item lock. */
    public function restore(Request $request, $id): RedirectResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $sell = $this->trashQuery()->findOrFail($id);
            Item::withTrashed()->lockForUpdate()->find($sell->item_id);

            return $this->restoreFromTrash($request, $id);
        });
    }

    public function voucher(ItemSell $sell)
    {
        $sell->load(['item', 'soldTo']);

        return view('inventory::sell.voucher', compact('sell'));
    }

    public function adjust(Request $request, ItemSell $sell)
    {
        $data = $request->validate([
            'return_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->inventory->adjustSell($sell, (int) $data['return_quantity'], $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('inventory.sell.show', $sell)->with('status', __('a7.return_recorded'));
    }

    private function formData(?ItemSell $sell = null): array
    {
        return [
            'items' => Item::withStockSums()->where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn ($it) => [$it->id => $it->name.' ('.__('a7.in_stock', ['n' => $it->stock]).')']),
            'stores' => ItemStore::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $sell?->item_store_id))->orderBy('name')->pluck('name', 'id'),
            'users' => User::where('is_active', true)->orWhere('id', $sell?->sold_to)->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
