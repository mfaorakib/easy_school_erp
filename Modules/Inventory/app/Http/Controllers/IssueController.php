<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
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
use Modules\Inventory\Models\ItemIssue;
use Modules\Inventory\Models\ItemStore;
use Modules\Inventory\Services\InventoryService;
use RuntimeException;

/**
 * Stock-out (returnable). Stock is derived from the live, not-yet-returned issues, so moving an
 * issue to the trash gives its quantity back to stock; Restore takes it out again (and is
 * refused if that stock is no longer there).
 */
class IssueController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    public function __construct(private readonly InventoryService $inventory) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show']),
            new Middleware('permission:inventory.edit', only: ['create', 'store', 'edit', 'update', 'returnItem']),
            new Middleware('permission:inventory.delete', only: ['destroy', 'restore', 'forceDestroy']),
        ];
    }

    protected function trashModel(): string
    {
        return ItemIssue::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->item?->name ?? '#'.$model->item_id).' ×'.$model->quantity;
    }

    public function index(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'item_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,returned'],
        ]);

        $issues = $this->scopeTrash(ItemIssue::with(['item', 'issuedTo']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['note', 'item.name', 'issuedTo.name']))
            ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', (int) $request->input('item_id')))
            ->when($request->input('status') === 'open', fn ($q) => $q->where('is_returned', false))
            ->when($request->input('status') === 'returned', fn ($q) => $q->where('is_returned', true))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('issue_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('issue_date', '<=', $request->input('to')))
            ->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('inventory::issue.index', [
            'issues' => $issues,
            'itemOptions' => Item::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(ItemIssue $issue)
    {
        $issue->load(['item', 'store', 'issuedTo', 'issuer']);

        return view('inventory::issue.show', compact('issue'));
    }

    public function create()
    {
        return view('inventory::issue.form', ['issue' => new ItemIssue(['issue_date' => now()->toDateString()])] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id,deleted_at,NULL'],
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'issued_to' => ['nullable', 'integer', 'exists:users,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'issue_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'issue_date.before_or_equal' => __('a7.date_not_future'),
        ]);

        try {
            $this->inventory->issue($data);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('inventory.issue.index')->with('status', __('a7.item_issued'));
    }

    public function edit(ItemIssue $issue)
    {
        $issue->load('item');

        return view('inventory::issue.form', compact('issue') + $this->formData($issue));
    }

    /** Who it went to, where it came from and the note — the quantity and date are the ledger. */
    public function update(Request $request, ItemIssue $issue)
    {
        $data = $request->validate([
            'item_store_id' => ['nullable', 'integer', 'exists:item_stores,id,deleted_at,NULL'],
            'issued_to' => ['nullable', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $issue->update($data);

        return redirect()->route('inventory.issue.index')->with('status', __('a7.updated', ['name' => $this->trashName($issue)]));
    }

    public function destroy(ItemIssue $issue)
    {
        $issue->delete();

        return redirect()->route('inventory.issue.index')->with('status', __('a7.voided', ['name' => $this->trashName($issue)]));
    }

    /** Restoring an open issue takes stock out again: check and write under the item lock. */
    public function restore(Request $request, $id): RedirectResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $issue = $this->trashQuery()->findOrFail($id);
            Item::withTrashed()->lockForUpdate()->find($issue->item_id);

            return $this->restoreFromTrash($request, $id);
        });
    }

    public function returnItem(ItemIssue $issue)
    {
        $this->inventory->returnIssue($issue);

        return redirect()->route('inventory.issue.index')->with('status', __('a7.item_returned'));
    }

    private function formData(?ItemIssue $issue = null): array
    {
        return [
            'items' => Item::withStockSums()->where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn ($it) => [$it->id => $it->name.' ('.__('a7.in_stock', ['n' => $it->stock]).')']),
            'stores' => ItemStore::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $issue?->item_store_id))->orderBy('name')->pluck('name', 'id'),
            'users' => User::where('is_active', true)->orWhere('id', $issue?->issued_to)->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
