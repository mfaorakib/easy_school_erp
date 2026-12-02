<?php

namespace Modules\Wallet\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;
use RuntimeException;

/**
 * Wallet money movements. Every deposit/withdraw updates the wallet balance and
 * writes a ledger row snapshotting the resulting balance. Debits are guarded
 * against insufficient funds so the balance can never go negative.
 *
 * A ledger row is never simply deleted: trash() REVERSES its effect on the
 * wallet's balance (and on the running balance of every later row), restore()
 * applies it again, and either is refused if it would leave the wallet — now, or
 * at any point in its history — below zero. Only a row that is already in the trash
 * (its effect already reversed) can be deleted for good.
 */
class WalletService
{
    public function ensureWallet(int $userId): Wallet
    {
        // A wallet is one-per-user for good (unique index, trash included): a trashed one is brought back.
        $wallet = Wallet::withTrashed()->where('user_id', $userId)->first();

        if (! $wallet) {
            return Wallet::create(['user_id' => $userId, 'balance' => 0, 'is_active' => true]);
        }
        if ($wallet->trashed()) {
            $wallet->restore();
        }

        return $wallet;
    }

    public function deposit(Wallet $wallet, float $amount, ?string $note = null, ?string $date = null): WalletTransaction
    {
        return $this->post($wallet, 'credit', $amount, $note, $date);
    }

    public function withdraw(Wallet $wallet, float $amount, ?string $note = null, ?string $date = null): WalletTransaction
    {
        return $this->post($wallet, 'debit', $amount, $note, $date);
    }

    private function post(Wallet $wallet, string $type, float $amount, ?string $note, ?string $date): WalletTransaction
    {
        if ($amount <= 0) {
            throw new RuntimeException(__('a3.amount_positive'));
        }

        return DB::transaction(function () use ($wallet, $type, $amount, $note, $date) {
            // Lock the row so concurrent postings can't corrupt the balance.
            $fresh = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            if ($type === 'debit' && (float) $fresh->balance < $amount) {
                throw new RuntimeException(__('a3.wallet_insufficient', ['available' => number_format((float) $fresh->balance, 2)]));
            }

            $fresh->balance = (float) $fresh->balance + ($type === 'credit' ? $amount : -$amount);
            $fresh->save();

            return $fresh->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $fresh->balance,
                'note' => $note,
                'transacted_on' => $date ?: now()->toDateString(),
                'created_by' => Auth::id(),
            ]);
        });
    }

    /** What a ledger row does to its wallet's balance: a deposit adds, a withdrawal takes away. */
    public function effectOf(WalletTransaction $transaction): float
    {
        $amount = (float) $transaction->amount;

        return $transaction->type === 'credit' ? $amount : -$amount;
    }

    /**
     * "Delete" a ledger row: take its effect off the wallet and off the running
     * balance of every later row, then move it to the trash. Refused when that
     * would leave the wallet short — e.g. reversing a deposit whose money has
     * already been withdrawn.
     *
     * @throws ValidationException
     */
    public function trash(WalletTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $wallet = Wallet::whereKey($transaction->wallet_id)->lockForUpdate()->firstOrFail();

            $this->shift($wallet, $transaction, -$this->effectOf($transaction));
            $transaction->delete();
        });
    }

    /**
     * Bring a trashed row back and apply its effect again, with the same checks.
     *
     * @throws ValidationException
     */
    public function restore(WalletTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $wallet = Wallet::withTrashed()->whereKey($transaction->wallet_id)->lockForUpdate()->firstOrFail();

            if ($wallet->trashed()) {
                throw ValidationException::withMessages(['wallet_id' => __('a3.wallet_is_trashed')]);
            }

            $effect = $this->effectOf($transaction);

            // Its own snapshot: what the wallet held just before it, plus its effect.
            $before = WalletTransaction::where('wallet_id', $wallet->id)->where('id', '<', $transaction->id)->orderByDesc('id')->value('balance_after');

            $own = round((float) $before + $effect, 2);
            if ($own < 0) {
                throw ValidationException::withMessages([
                    'amount' => __('a3.wallet_cannot_reverse', ['available' => number_format((float) $wallet->balance, 2)]),
                ]);
            }

            $this->shift($wallet, $transaction, $effect);

            $transaction->restore();
            $transaction->update(['balance_after' => $own]);
        });
    }

    /**
     * Apply `$delta` to the wallet and to every live row after `$transaction`,
     * after checking none of them would go below zero.
     */
    private function shift(Wallet $wallet, WalletTransaction $transaction, float $delta): void
    {
        $later = WalletTransaction::where('wallet_id', $wallet->id)->where('id', '>', $transaction->id);
        $lowest = $later->min('balance_after');

        $newBalance = round((float) $wallet->balance + $delta, 2);

        if ($delta < 0 && ($newBalance < 0 || ($lowest !== null && round((float) $lowest + $delta, 2) < 0))) {
            throw ValidationException::withMessages([
                'amount' => __('a3.wallet_cannot_reverse', ['available' => number_format((float) $wallet->balance, 2)]),
            ]);
        }

        if ($delta != 0.0) {
            WalletTransaction::where('wallet_id', $wallet->id)->where('id', '>', $transaction->id)->increment('balance_after', $delta);
        }

        $wallet->balance = $newBalance;
        $wallet->save();
    }
}
