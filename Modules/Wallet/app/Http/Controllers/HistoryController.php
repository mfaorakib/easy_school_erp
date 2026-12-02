<?php

namespace Modules\Wallet\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;

/** The full wallet ledger, filterable. The row actions are the ones on Wallet transactions (same routes). */
class HistoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:wallet.view', only: ['index']),
        ];
    }

    public function index(Request $request)
    {
        $walletId = $request->integer('wallet_id') ?: null;
        $type = in_array($request->input('type'), ['credit', 'debit'], true) ? $request->input('type') : null;
        $from = $request->input('from');
        $to = $request->input('to');

        $wallets = Wallet::with('user')->get()->mapWithKeys(fn ($w) => [$w->id => $w->user?->name ?? '#'.$w->user_id])->all();

        $query = WalletTransaction::with('wallet.user');
        $query = $request->boolean('trashed') ? $query->onlyTrashed() : $query;

        $transactions = $query
            ->when($walletId, fn ($q) => $q->where('wallet_id', $walletId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($from, fn ($q) => $q->whereDate('transacted_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transacted_on', '<=', $to))
            ->when(trim((string) $request->query('q', '')) !== '', function ($q) use ($request) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $request->query('q'))).'%';

                $q->where(fn ($w) => $w->where('note', 'like', $like)
                    ->orWhereHas('wallet.user', fn ($u) => $u->where('name', 'like', $like)));
            })
            ->latest('transacted_on')
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('wallet::history.index', compact('wallets', 'transactions', 'walletId', 'type', 'from', 'to'));
    }
}
