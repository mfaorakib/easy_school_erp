<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

/**
 * A wallet transaction is a ledger row. "Delete" reverses its effect on the wallet
 * balance (and on the running balance after it), "Restore" applies it again, and
 * neither may leave the wallet below zero. Only a trashed row is deleted for good.
 */
class WalletTrashTest extends TestCase
{
    use RefreshDatabase;

    private Wallet $wallet;

    private WalletService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->wallet = Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'is_active' => true]);
        $this->service = app(WalletService::class);
    }

    private function balance(): float
    {
        return (float) $this->wallet->fresh()->balance;
    }

    // ------------------------------------------------------------ transactions

    public function test_deleting_a_deposit_reverses_the_balance_and_restoring_applies_it_again(): void
    {
        $deposit = $this->service->deposit($this->wallet, 500, 'Gift');
        $this->assertSame(500.0, $this->balance());

        $this->delete(route('wallet.transactions.destroy', $deposit))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($deposit);
        $this->assertSame(0.0, $this->balance());

        $this->get(route('wallet.transactions.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('transactions', fn ($p) => $p->total() === 1);

        $this->post(route('wallet.transactions.restore', $deposit->id))->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($deposit);
        $this->assertSame(500.0, $this->balance());
        $this->assertEquals(500, $deposit->fresh()->balance_after);
    }

    public function test_a_deposit_whose_money_has_been_withdrawn_cannot_be_reversed(): void
    {
        $deposit = $this->service->deposit($this->wallet, 500);
        $this->service->withdraw($this->wallet, 400);

        $this->delete(route('wallet.transactions.destroy', $deposit))->assertSessionHasErrors('amount');

        $this->assertNotSoftDeleted($deposit);
        $this->assertSame(100.0, $this->balance());
    }

    public function test_reversing_a_deposit_is_refused_if_a_later_withdrawal_leans_on_it_even_when_the_balance_would_stay_positive(): void
    {
        $first = $this->service->deposit($this->wallet, 100);
        $this->service->withdraw($this->wallet, 80);
        $this->service->deposit($this->wallet, 100);      // balance 120

        // Without the first deposit the 80 withdrawal would have had nothing to draw on.
        $this->delete(route('wallet.transactions.destroy', $first))->assertSessionHasErrors('amount');
        $this->assertSame(120.0, $this->balance());
    }

    public function test_reversing_a_withdrawal_gives_the_money_back_and_shifts_later_balances(): void
    {
        $this->service->deposit($this->wallet, 500);
        $withdrawal = $this->service->withdraw($this->wallet, 100);
        $later = $this->service->deposit($this->wallet, 50);   // balance 450, balance_after 450
        $this->assertEquals(450, $later->balance_after);

        $this->delete(route('wallet.transactions.destroy', $withdrawal))->assertSessionHasNoErrors();

        $this->assertSame(550.0, $this->balance());
        $this->assertEquals(550, $later->fresh()->balance_after);
    }

    public function test_a_withdrawal_cannot_be_restored_if_the_wallet_can_no_longer_cover_it(): void
    {
        $this->service->deposit($this->wallet, 500);
        $withdrawal = $this->service->withdraw($this->wallet, 400);
        $this->delete(route('wallet.transactions.destroy', $withdrawal));
        $this->assertSame(500.0, $this->balance());

        $this->service->withdraw($this->wallet, 300);      // balance 200

        $this->post(route('wallet.transactions.restore', $withdrawal->id))->assertSessionHasErrors('amount');
        $this->assertSoftDeleted($withdrawal);
        $this->assertSame(200.0, $this->balance());
    }

    public function test_a_row_is_deleted_for_good_only_from_the_trash(): void
    {
        $deposit = $this->service->deposit($this->wallet, 50);

        $this->delete(route('wallet.transactions.force', $deposit->id))->assertSessionHas('error');
        $this->assertNotNull(WalletTransaction::find($deposit->id));
        $this->assertSame(50.0, $this->balance());

        $this->delete(route('wallet.transactions.destroy', $deposit));
        $this->delete(route('wallet.transactions.force', $deposit->id))->assertSessionHas('status');
        $this->assertNull(WalletTransaction::withTrashed()->find($deposit->id));
        $this->assertSame(0.0, $this->balance());
    }

    public function test_only_the_note_and_the_date_can_be_edited(): void
    {
        $deposit = $this->service->deposit($this->wallet, 50, 'old');

        $this->put(route('wallet.transactions.update', $deposit), [
            'note' => 'new', 'transacted_on' => now()->subDay()->toDateString(), 'amount' => 999999, 'type' => 'debit',
        ])->assertSessionHasNoErrors();

        $deposit->refresh();
        $this->assertSame('new', $deposit->note);
        $this->assertEquals(50, $deposit->amount);
        $this->assertSame('credit', $deposit->type);
        $this->assertSame(50.0, $this->balance());

        $this->put(route('wallet.transactions.update', $deposit), ['note' => 'x', 'transacted_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('transacted_on');
    }

    public function test_the_ledger_has_no_bulk_actions_and_is_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->service->deposit($this->wallet, 1, sprintf('Note %02d', $i));
        }

        $this->post(route('wallet.transactions.bulk'), ['action' => 'delete', 'ids' => [1]])->assertSessionHas('error');

        $this->get(route('wallet.transactions.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
        $this->get(route('wallet.transactions.index', ['q' => 'Note 07']))->assertOk()->assertSee('Note 07')->assertDontSee('Note 08');
        $this->get(route('wallet.history.index', ['wallet_id' => $this->wallet->id, 'per_page' => 10]))->assertOk()->assertSee('Showing 1–10 of 25');
    }

    public function test_posting_a_withdrawal_larger_than_the_balance_is_a_field_error(): void
    {
        $this->service->deposit($this->wallet, 100);

        $this->post(route('wallet.transactions.store'), [
            'wallet_id' => $this->wallet->id, 'type' => 'debit', 'amount' => 100.01, 'transacted_on' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->assertSame(100.0, $this->balance());
    }

    // ------------------------------------------------------------------ wallets

    public function test_a_wallet_with_a_balance_cannot_be_deleted_and_an_empty_one_goes_to_the_trash_and_back(): void
    {
        $this->service->deposit($this->wallet, 30);
        $this->delete(route('wallet.wallets.destroy', $this->wallet))->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->wallet);

        $empty = Wallet::create(['user_id' => User::create(['name' => 'Empty', 'username' => 'empty', 'password' => bcrypt('x'), 'is_active' => true])->id, 'balance' => 0, 'is_active' => true]);
        $this->delete(route('wallet.wallets.destroy', $empty))->assertSessionHas('status');
        $this->assertSoftDeleted($empty);

        $this->get(route('wallet.wallets.index', ['trashed' => 1]))->assertOk()->assertViewHas('wallets', fn ($p) => $p->total() === 1);
        $this->post(route('wallet.wallets.restore', $empty->id));
        $this->assertNotSoftDeleted($empty);
    }

    public function test_a_wallet_with_a_ledger_is_never_deleted_for_good_but_one_without_is(): void
    {
        $this->service->deposit($this->wallet, 30);
        $this->service->withdraw($this->wallet, 30);
        $this->delete(route('wallet.wallets.destroy', $this->wallet))->assertSessionHas('status');
        $this->delete(route('wallet.wallets.force', $this->wallet->id))->assertSessionHas('error');
        $this->assertNotNull(Wallet::withTrashed()->find($this->wallet->id));
        $this->assertSame(2, WalletTransaction::count());

        $blank = Wallet::create(['user_id' => User::create(['name' => 'Blank', 'username' => 'blank', 'password' => bcrypt('x'), 'is_active' => true])->id, 'balance' => 0, 'is_active' => true]);
        $blank->delete();
        $this->delete(route('wallet.wallets.force', $blank->id))->assertSessionHas('status');
        $this->assertNull(Wallet::withTrashed()->find($blank->id));
    }

    public function test_a_user_whose_wallet_is_in_the_trash_cannot_get_a_second_one(): void
    {
        $this->wallet->delete();

        $this->post(route('wallet.wallets.store'), ['user_id' => $this->wallet->user_id])->assertSessionHasErrors('user_id');
        $this->assertSame(1, Wallet::withTrashed()->count());
    }

    public function test_the_wallet_list_is_paginated_and_a_wallet_can_be_switched_off_but_not_given_a_new_balance(): void
    {
        foreach (range(1, 12) as $i) {
            $u = User::create(['name' => sprintf('Holder %02d', $i), 'username' => 'holder'.$i, 'password' => bcrypt('x'), 'is_active' => true]);
            Wallet::create(['user_id' => $u->id, 'balance' => 0, 'is_active' => true]);
        }

        $this->get(route('wallet.wallets.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–13 of 13');

        $this->put(route('wallet.wallets.update', $this->wallet), ['is_active' => 0, 'balance' => 999999])->assertSessionHasNoErrors();
        $this->assertFalse($this->wallet->fresh()->is_active);
        $this->assertSame(0.0, $this->balance());

        // An inactive wallet takes no deposits.
        $this->post(route('wallet.transactions.store'), [
            'wallet_id' => $this->wallet->id, 'type' => 'credit', 'amount' => 5, 'transacted_on' => now()->toDateString(),
        ])->assertSessionHasErrors('wallet_id');
    }

    public function test_a_user_without_wallet_manage_permission_cannot_delete_restore_or_force_delete(): void
    {
        $deposit = $this->service->deposit($this->wallet, 10);
        $this->actingAsRole('accountant');   // has wallet.view only

        $this->get(route('wallet.transactions.index'))->assertOk();
        $this->delete(route('wallet.transactions.destroy', $deposit))->assertForbidden();
        $this->post(route('wallet.transactions.restore', $deposit->id))->assertForbidden();
        $this->delete(route('wallet.transactions.force', $deposit->id))->assertForbidden();
        $this->delete(route('wallet.wallets.destroy', $this->wallet))->assertForbidden();
    }
}
