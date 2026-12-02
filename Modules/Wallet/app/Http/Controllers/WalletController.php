<?php

namespace Modules\Wallet\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Services\WalletService;

/**
 * Wallets. A wallet holds money, so one with a balance cannot be deleted (empty it
 * first), and one with a ledger is never deleted for good — the history would go
 * with it. No bulk actions.
 */
class WalletController extends Controller implements HasMiddleware
{
    use ManagesTrash { forceDestroy as protected trashForceDestroy; }

    /** Opening a wallet needs `wallet.create`; switching one on/off `wallet.edit`; trashing, restoring or deleting one `wallet.delete`. */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:wallet.view', only: ['index', 'show']),
            new Middleware('permission:wallet.create', only: ['create', 'store']),
            new Middleware('permission:wallet.edit', only: ['edit', 'update']),
            new Middleware('permission:wallet.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly WalletService $service) {}

    protected function trashModel(): string
    {
        return Wallet::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->user?->name ?? '#'.$model->user_id;
    }

    public function index(Request $request)
    {
        $status = $request->input('status');

        $wallets = $this->scopeTrash(Wallet::query()->with('user')->withCount('transactions'), $request)
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $status === 'active'))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['user.name', 'user.username', 'user.email']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('wallet::wallets.index', compact('wallets', 'status'));
    }

    public function show(Wallet $wallet)
    {
        $wallet->load('user');
        $recent = $wallet->transactions()->latest('id')->limit(10)->get();

        return view('wallet::wallets.show', compact('wallet', 'recent'));
    }

    public function create()
    {
        // A user whose wallet is in the trash is not offered: that wallet is restored, not duplicated.
        $users = User::where('is_active', true)
            ->whereNotIn('id', Wallet::withTrashed()->pluck('user_id'))
            ->orderBy('name')->get()
            ->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.($u->email ?? $u->username).')']);

        return view('wallet::wallets.form', ['wallet' => new Wallet, 'users' => $users]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id', 'unique:wallets,user_id'],
        ], [
            'user_id.unique' => __('a3.wallet_exists'),
        ]);

        $this->service->ensureWallet($request->integer('user_id'));

        return redirect()->route('wallet.wallets.index')->with('status', __('a3.wallet_opened'));
    }

    public function edit(Wallet $wallet)
    {
        $wallet->load('user');

        return view('wallet::wallets.form', ['wallet' => $wallet, 'users' => null]);
    }

    /** The owner and the balance are not editable (the balance only moves through the ledger); a wallet can be switched on and off. */
    public function update(Request $request, Wallet $wallet)
    {
        $request->validate(['is_active' => ['nullable', 'boolean']]);

        $wallet->update(['is_active' => $request->boolean('is_active')]);

        return redirect()->route('wallet.wallets.index')->with('status', __('a3.wallet_updated'));
    }

    public function destroy(Wallet $wallet): RedirectResponse
    {
        if ((float) $wallet->balance !== 0.0) {
            return back()->with('error', __('a3.wallet_has_balance', ['balance' => number_format((float) $wallet->balance, 2)]));
        }

        $name = $this->trashName($wallet->load('user'));
        $wallet->delete();

        return redirect()->route('wallet.wallets.index')->with('status', __('kit.trashed', ['name' => $name]));
    }

    /** A wallet with a ledger is kept for good: deleting it would cascade away its history. */
    public function forceDestroy(Request $request, $id): RedirectResponse
    {
        $wallet = $this->trashQuery()->findOrFail($id);

        if ($wallet->trashed() && $wallet->transactions()->withTrashed()->exists()) {
            return back()->with('error', __('a3.wallet_has_history'));
        }

        return $this->trashForceDestroy($request, $id);
    }

    /** No bulk actions on wallets. */
    public function bulk(Request $request): RedirectResponse
    {
        return back()->with('error', __('a3.no_bulk_ledger'));
    }
}
