<?php

namespace Modules\Wallet\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;
use Modules\Wallet\Services\WalletService;
use RuntimeException;

/**
 * Wallet deposits / withdrawals — a ledger.
 *
 * "Delete" reverses the row's effect on the wallet's balance (and the running
 * balance of the rows after it) and moves it to the trash; "Restore" applies it
 * again; both are refused if they would leave the wallet below zero. Only a row
 * already in the trash can be deleted for good. Editing changes the note and the
 * date only — an amount is corrected by reversing the row and posting a new one.
 * There are no bulk actions on a ledger.
 */
class TransactionController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** Posting a deposit/withdrawal needs `wallet.manage`; editing its note/date `wallet.edit`; reversing, restoring or deleting a row `wallet.delete`. */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:wallet.view', only: ['index', 'show']),
            new Middleware('permission:wallet.manage', only: ['store']),
            new Middleware('permission:wallet.edit', only: ['edit', 'update']),
            new Middleware('permission:wallet.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly WalletService $service) {}

    protected function trashModel(): string
    {
        return WalletTransaction::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')).' '.number_format((float) $model->amount, 2);
    }

    public function index(Request $request)
    {
        $wallets = Wallet::with('user')->where('is_active', true)->get()
            ->mapWithKeys(fn ($w) => [$w->id => ($w->user?->name ?? '—').' — '.__('ui.balance').': '.number_format($w->balance, 2)]);

        $transactions = $this->listing($request)->paginate(TableQuery::perPage($request))->withQueryString();

        return view('wallet::transactions.index', [
            'wallets' => $wallets,
            'transactions' => $transactions,
            'walletFilter' => Wallet::with('user')->get()->mapWithKeys(fn ($w) => [$w->id => $w->user?->name ?? '#'.$w->user_id])->all(),
        ]);
    }

    public function show(WalletTransaction $transaction)
    {
        $transaction->load('wallet.user');

        return view('wallet::transactions.show', compact('transaction'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'wallet_id' => ['required', Rule::exists('wallets', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'type' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:255'],
            // A record of something that already happened — a future date is a typo.
            'transacted_on' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], [
            'transacted_on.before_or_equal' => __('a3.date_not_future'),
            'transacted_on.after_or_equal' => __('a3.date_too_old'),
        ]);

        $wallet = Wallet::findOrFail($data['wallet_id']);

        try {
            $data['type'] === 'credit'
                ? $this->service->deposit($wallet, (float) $data['amount'], $data['note'] ?? null, $data['transacted_on'])
                : $this->service->withdraw($wallet, (float) $data['amount'], $data['note'] ?? null, $data['transacted_on']);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()
            ->route('wallet.transactions.index')
            ->with('status', __('a3.transaction_posted'));
    }

    public function edit(WalletTransaction $transaction)
    {
        $transaction->load('wallet.user');

        return view('wallet::transactions.form', compact('transaction'));
    }

    public function update(Request $request, WalletTransaction $transaction)
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
            'transacted_on' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], [
            'transacted_on.before_or_equal' => __('a3.date_not_future'),
            'transacted_on.after_or_equal' => __('a3.date_too_old'),
        ]);

        $transaction->update($data);

        return redirect()->route('wallet.transactions.index')->with('status', __('a3.transaction_updated'));
    }

    public function destroy(WalletTransaction $transaction): RedirectResponse
    {
        $this->service->trash($transaction);

        return redirect()->route('wallet.transactions.index')
            ->with('status', __('kit.trashed', ['name' => $this->trashName($transaction)]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $transaction = $this->trashQuery()->findOrFail($id);

        if ($transaction->trashed()) {
            $this->service->restore($transaction);
        }

        return back()->with('status', __('kit.restored', ['name' => $this->trashName($transaction)]));
    }

    /** No bulk actions on the ledger. */
    public function bulk(Request $request): RedirectResponse
    {
        return back()->with('error', __('a3.no_bulk_ledger'));
    }

    /** @return \Illuminate\Database\Eloquent\Builder<WalletTransaction> */
    private function listing(Request $request)
    {
        // `wallet` / `kind`, not `wallet_id` / `type`: the post form on the same page owns those names.
        $walletId = $request->integer('wallet') ?: null;
        $type = in_array($request->query('kind'), ['credit', 'debit'], true) ? $request->query('kind') : null;

        return $this->scopeTrash(WalletTransaction::query()->with('wallet.user'), $request)
            ->when($walletId, fn ($q) => $q->where('wallet_id', $walletId))
            ->when($type, fn ($q) => $q->where('type', $type))
            // TableQuery::search only reaches one relation deep; the user is two (wallet.user).
            ->when(trim((string) $request->query('q', '')) !== '', function ($q) use ($request) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $request->query('q'))).'%';

                $q->where(fn ($w) => $w->where('note', 'like', $like)
                    ->orWhereHas('wallet.user', fn ($u) => $u->where('name', 'like', $like)));
            })
            ->latest('transacted_on')
            ->latest('id');
    }
}
