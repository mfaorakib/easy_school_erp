<?php

namespace Modules\Accounting\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;
use Tests\TestCase;

/**
 * The trash contract (delete -> Trash tab -> restore -> delete forever) for the
 * accounting resources, and what makes it safe for money: trashing a ledger row
 * takes its effect out of the derived bank balance, restoring puts it back, and
 * neither may leave a bank account below zero.
 */
class AccountingTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function mkHead(string $name = 'Donations', string $type = 'income'): AccountHead
    {
        return AccountHead::create(['name' => $name, 'type' => $type, 'is_active' => true]);
    }

    private function bank(float $opening = 0, string $name = 'Sonali'): BankAccount
    {
        return BankAccount::create(['bank_name' => $name, 'opening_balance' => $opening, 'is_active' => true]);
    }

    private function balance(BankAccount $bank): float
    {
        return app(AccountingService::class)->bankBalance($bank->fresh());
    }

    private function tx(string $type, float $amount, ?BankAccount $bank = null, string $title = 'Entry'): AccountTransaction
    {
        $head = AccountHead::where('type', $type)->first() ?? $this->mkHead($type === 'income' ? 'In' : 'Out', $type);

        return AccountTransaction::create([
            'type' => $type, 'account_head_id' => $head->id, 'bank_account_id' => $bank?->id, 'title' => $title,
            'amount' => $amount, 'transaction_date' => now()->toDateString(), 'payment_method' => $bank ? 'bank' : 'cash',
        ]);
    }

    // ------------------------------------------------------------------ heads

    public function test_a_head_goes_to_the_trash_and_comes_back(): void
    {
        $head = $this->mkHead();

        $this->delete(route('accounting.heads.destroy', $head))->assertRedirect();
        $this->assertSoftDeleted($head);

        $this->get(route('accounting.heads.index', ['trashed' => 1, 'q' => 'Donations']))->assertOk()
            ->assertViewHas('heads', fn ($p) => $p->total() === 1 && $p->first()->is($head));

        $this->post(route('accounting.heads.restore', $head->id))->assertRedirect();
        $this->assertNotSoftDeleted($head);
    }

    public function test_a_head_with_transactions_cannot_be_deleted_singly_or_in_bulk(): void
    {
        $used = $this->mkHead('Used');
        $free = $this->mkHead('Free');
        AccountTransaction::create([
            'type' => 'income', 'account_head_id' => $used->id, 'title' => 'x', 'amount' => 10,
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash',
        ]);

        $this->delete(route('accounting.heads.destroy', $used))->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);

        $this->post(route('accounting.heads.bulk'), ['action' => 'delete', 'ids' => [$used->id, $free->id]])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($free);

        $this->post(route('accounting.heads.bulk'), ['action' => 'force', 'ids' => [$free->id]]);
        $this->assertNull(AccountHead::withTrashed()->find($free->id));
    }

    public function test_head_force_delete_only_works_from_the_trash(): void
    {
        $head = $this->mkHead();

        $this->delete(route('accounting.heads.force', $head->id))->assertSessionHas('error');
        $this->assertNotNull(AccountHead::find($head->id));

        $head->delete();
        $this->delete(route('accounting.heads.force', $head->id))->assertSessionHas('status');
        $this->assertNull(AccountHead::withTrashed()->find($head->id));
    }

    public function test_the_head_list_is_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->mkHead(sprintf('Head %02d', $i));
        }

        $this->get(route('accounting.heads.index', ['per_page' => 10, 'page' => 2, 'q' => 'Head']))
            ->assertOk()->assertSee('Head 11')->assertDontSee('Head 01')->assertSee('Showing 11–20 of 25');

        $this->get(route('accounting.heads.index', ['q' => 'Head 07']))->assertOk()->assertSee('Head 07')->assertDontSee('Head 08');
    }

    public function test_a_head_name_must_be_unique_for_its_type_and_a_used_head_keeps_its_type(): void
    {
        $this->mkHead('Fees');
        $head = $this->mkHead('Locked');

        $this->post(route('accounting.heads.store'), ['name' => 'Fees', 'type' => 'income'])->assertSessionHasErrors('name');
        $this->post(route('accounting.heads.store'), ['name' => 'Fees', 'type' => 'expense'])->assertSessionHasNoErrors();

        AccountTransaction::create([
            'type' => 'income', 'account_head_id' => $head->id, 'title' => 'x', 'amount' => 10,
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash',
        ]);
        $this->put(route('accounting.heads.update', $head), ['name' => 'Locked', 'type' => 'expense'])->assertSessionHasErrors('type');
    }

    // ------------------------------------------------------------------ banks

    public function test_a_bank_account_with_history_cannot_be_deleted_but_an_empty_one_can(): void
    {
        $used = $this->bank(0, 'Used');
        $empty = $this->bank(0, 'Empty');
        $this->tx('income', 50, $used);

        $this->delete(route('accounting.banks.destroy', $used))->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);

        $this->delete(route('accounting.banks.destroy', $empty))->assertSessionHas('status');
        $this->assertSoftDeleted($empty);
        $this->post(route('accounting.banks.restore', $empty->id));
        $this->assertNotSoftDeleted($empty);
    }

    public function test_the_bank_list_is_paginated_and_shows_balances(): void
    {
        foreach (range(1, 12) as $i) {
            $this->bank(100 * $i, sprintf('Bank %02d', $i));
        }

        $this->get(route('accounting.banks.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Bank 11')->assertSee('1,100.00');
    }

    // ------------------------------------------------------------ transactions

    public function test_trashing_an_income_takes_it_off_the_bank_balance_and_restoring_puts_it_back(): void
    {
        $bank = $this->bank(0);
        $income = $this->tx('income', 500, $bank);
        $this->assertSame(500.0, $this->balance($bank));

        $this->delete(route('accounting.transactions.destroy', $income))->assertRedirect();
        $this->assertSoftDeleted($income);
        $this->assertSame(0.0, $this->balance($bank));

        $this->post(route('accounting.transactions.restore', $income->id))->assertRedirect();
        $this->assertSame(500.0, $this->balance($bank));
    }

    public function test_an_income_whose_money_was_already_spent_cannot_be_trashed(): void
    {
        $bank = $this->bank(0);
        $income = $this->tx('income', 500, $bank);
        $this->tx('expense', 400, $bank);

        $this->delete(route('accounting.transactions.destroy', $income))->assertSessionHasErrors('amount');

        $this->assertNotSoftDeleted($income);
        $this->assertSame(100.0, $this->balance($bank));
    }

    public function test_an_expense_cannot_be_restored_into_an_overdraft(): void
    {
        $bank = $this->bank(0);
        $this->tx('income', 500, $bank);
        $expense = $this->tx('expense', 400, $bank);

        $this->delete(route('accounting.transactions.destroy', $expense))->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance($bank));

        // Spend the money elsewhere, then try to bring the first expense back.
        $this->tx('expense', 300, $bank, 'Other');
        $this->post(route('accounting.transactions.restore', $expense->id))->assertSessionHasErrors('amount');

        $this->assertSoftDeleted($expense);
        $this->assertSame(200.0, $this->balance($bank));
    }

    public function test_a_transaction_is_deleted_for_good_only_from_the_trash(): void
    {
        $tx = $this->tx('income', 20);

        $this->delete(route('accounting.transactions.force', $tx->id))->assertSessionHas('error');
        $this->assertNotNull(AccountTransaction::find($tx->id));

        $tx->delete();
        $this->delete(route('accounting.transactions.force', $tx->id))->assertSessionHas('status');
        $this->assertNull(AccountTransaction::withTrashed()->find($tx->id));
    }

    public function test_auto_posted_transactions_are_locked_here_but_can_be_viewed(): void
    {
        $head = $this->mkHead('Tuition Fees');
        $auto = AccountTransaction::create([
            'type' => 'income', 'account_head_id' => $head->id, 'title' => 'Fee', 'amount' => 10,
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash', 'source_module' => 'fees', 'source_id' => 1,
        ]);

        $this->get(route('accounting.transactions.show', $auto))->assertOk();
        $this->get(route('accounting.transactions.edit', $auto))->assertForbidden();
        $this->delete(route('accounting.transactions.destroy', $auto))->assertForbidden();
        $this->assertNotSoftDeleted($auto);
    }

    public function test_the_ledger_has_no_bulk_actions_and_is_paginated_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->tx('income', $i, null, sprintf('Row %02d', $i));
        }

        $this->post(route('accounting.transactions.bulk'), ['action' => 'delete', 'ids' => [1]])->assertSessionHas('error');

        $this->get(route('accounting.transactions.index', ['type' => 'income', 'per_page' => 10, 'page' => 3]))
            ->assertOk()->assertSee('Showing 21–25 of 25');
        $this->get(route('accounting.transactions.index', ['type' => 'income', 'q' => 'Row 07']))
            ->assertOk()->assertSee('Row 07')->assertDontSee('Row 08');
    }

    // --------------------------------------------------------------- transfers

    public function test_trashing_a_transfer_moves_the_money_back_and_restoring_moves_it_again(): void
    {
        $a = $this->bank(1000, 'A');
        $b = $this->bank(0, 'B');
        $transfer = app(AccountingService::class)->transfer($a->id, $b->id, 300, 'Top-up', now()->toDateString());
        $this->assertSame(700.0, $this->balance($a));
        $this->assertSame(300.0, $this->balance($b));

        $this->delete(route('accounting.transfers.destroy', $transfer))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($transfer);
        $this->assertSame(1000.0, $this->balance($a));
        $this->assertSame(0.0, $this->balance($b));

        $this->post(route('accounting.transfers.restore', $transfer->id))->assertSessionHasNoErrors();
        $this->assertSame(700.0, $this->balance($a));
        $this->assertSame(300.0, $this->balance($b));
    }

    public function test_a_transfer_cannot_be_trashed_when_the_receiving_account_has_spent_it(): void
    {
        $a = $this->bank(1000, 'A');
        $b = $this->bank(0, 'B');
        $transfer = app(AccountingService::class)->transfer($a->id, $b->id, 300, null, now()->toDateString());
        $this->tx('expense', 250, $b);

        $this->delete(route('accounting.transfers.destroy', $transfer))->assertSessionHasErrors('amount');
        $this->assertNotSoftDeleted($transfer);
    }

    public function test_a_transfer_can_have_its_purpose_and_date_corrected_but_not_its_amount(): void
    {
        $a = $this->bank(1000, 'A');
        $b = $this->bank(0, 'B');
        $transfer = app(AccountingService::class)->transfer($a->id, $b->id, 300, 'Old', now()->toDateString());

        $this->put(route('accounting.transfers.update', $transfer), ['purpose' => 'New', 'transfer_date' => now()->toDateString(), 'amount' => 999])
            ->assertSessionHasNoErrors();

        $this->assertSame('New', $transfer->fresh()->purpose);
        $this->assertEquals(300, $transfer->fresh()->amount);
        $this->put(route('accounting.transfers.update', $transfer), ['transfer_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('transfer_date');
    }

    public function test_transfers_are_deleted_for_good_only_from_the_trash(): void
    {
        $a = $this->bank(1000, 'A');
        $b = $this->bank(0, 'B');
        $transfer = app(AccountingService::class)->transfer($a->id, $b->id, 10, null, now()->toDateString());

        $this->delete(route('accounting.transfers.force', $transfer->id))->assertSessionHas('error');
        $transfer->delete();
        $this->delete(route('accounting.transfers.force', $transfer->id))->assertSessionHas('status');
        $this->assertNull(AccountTransfer::withTrashed()->find($transfer->id));
    }

    // ------------------------------------------------------------- permissions

    public function test_a_user_without_delete_permission_cannot_trash_restore_or_force_delete(): void
    {
        $head = $this->mkHead();
        $this->actingAsRole('teacher');

        $this->get(route('accounting.heads.index'))->assertForbidden();
        $this->delete(route('accounting.heads.destroy', $head))->assertForbidden();
        $this->post(route('accounting.heads.restore', $head->id))->assertForbidden();
        $this->delete(route('accounting.heads.force', $head->id))->assertForbidden();
        $this->post(route('accounting.heads.bulk'), ['action' => 'delete', 'ids' => [$head->id]])->assertForbidden();
        $this->assertNotSoftDeleted($head);
    }
}
