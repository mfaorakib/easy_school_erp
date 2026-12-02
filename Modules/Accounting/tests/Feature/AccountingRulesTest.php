<?php

namespace Modules\Accounting\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;
use Tests\TestCase;

/**
 * QA A-3 (a 2030 expense auto-posted into this year's books), A-4 (no Refunds /
 * Salaries / Salary Advance / Supplies expense heads on the form) and VAL-1
 * (oversized numbers reaching the database as a 500).
 */
class AccountingRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    // ------------------------------------------------------------------- A-3

    public function test_a_future_dated_auto_posted_expense_is_booked_today(): void
    {
        $tx = app(AccountingService::class)->postFromSource('inventory_receive', 7, 'expense', 'Supplies', 250, '2030-01-01', 'Chalk');

        $this->assertNotNull($tx);
        $this->assertSame(now()->toDateString(), $tx->transaction_date->toDateString());
        $this->assertStringContainsString('2030-01-01', $tx->note);
    }

    public function test_a_past_or_present_auto_posted_date_is_kept(): void
    {
        $tx = app(AccountingService::class)->postFromSource('inventory_receive', 8, 'expense', 'Supplies', 250, '2026-03-04');

        $this->assertSame('2026-03-04', $tx->transaction_date->toDateString());
        $this->assertNull($tx->note);
    }

    public function test_a_hand_entered_transaction_cannot_be_dated_in_the_future_or_in_the_distant_past(): void
    {
        $head = AccountHead::create(['name' => 'Misc', 'type' => 'expense', 'is_active' => true]);
        $base = ['type' => 'expense', 'account_head_id' => $head->id, 'title' => 'x', 'amount' => 5, 'payment_method' => 'cash'];

        $this->post(route('accounting.transactions.store'), $base + ['transaction_date' => '2030-01-01'])->assertSessionHasErrors('transaction_date');
        $this->post(route('accounting.transactions.store'), $base + ['transaction_date' => '1900-01-01'])->assertSessionHasErrors('transaction_date');
        $this->post(route('accounting.transactions.store'), $base + ['transaction_date' => now()->toDateString()])->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------- A-4

    public function test_the_system_heads_are_on_the_expense_form_without_anything_being_posted_first(): void
    {
        $this->assertSame(0, AccountHead::count());

        $this->get(route('accounting.transactions.create', ['type' => 'expense']))->assertOk();

        $names = AccountHead::where('type', 'expense')->pluck('name')->all();
        foreach (['Salaries', 'Salary Advance', 'Supplies', 'Refunds & Returns (money out)'] as $name) {
            $this->assertContains($name, $names);
        }
        $this->get(route('accounting.transactions.create', ['type' => 'expense']))->assertSee('Salary Advance');
    }

    public function test_ensuring_the_system_heads_twice_does_not_duplicate_them_nor_revive_a_trashed_one(): void
    {
        $svc = app(AccountingService::class);
        $svc->ensureSystemHeads();
        $count = AccountHead::count();

        AccountHead::where('name', 'Supplies')->first()->delete();
        $svc->ensureSystemHeads();
        $svc->ensureSystemHeads();

        $this->assertSame($count, AccountHead::withTrashed()->count());
        $this->assertNull(AccountHead::where('name', 'Supplies')->first());
    }

    public function test_posting_to_a_trashed_system_head_brings_it_back_instead_of_duplicating_it(): void
    {
        $svc = app(AccountingService::class);
        $svc->ensureSystemHeads();
        AccountHead::where('name', 'Salaries')->first()->delete();

        $svc->postFromSource('payroll', 1, 'expense', 'Salaries', 100, now()->toDateString());

        $this->assertSame(1, AccountHead::withTrashed()->where('name', 'Salaries')->count());
        $this->assertNotNull(AccountHead::where('name', 'Salaries')->first());
    }

    // ----------------------------------------------------------------- VAL-1

    public function test_oversized_money_fields_are_field_errors_not_500s(): void
    {
        $head = AccountHead::create(['name' => 'Misc', 'type' => 'income', 'is_active' => true]);
        $bank = BankAccount::create(['bank_name' => 'B', 'opening_balance' => 0, 'is_active' => true]);

        $this->post(route('accounting.transactions.store'), [
            'type' => 'income', 'account_head_id' => $head->id, 'title' => 'x', 'amount' => 99999999999999,
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasErrors('amount');

        $this->post(route('accounting.banks.store'), ['bank_name' => 'Big', 'opening_balance' => 99999999999999])->assertSessionHasErrors('opening_balance');
        $this->post(route('accounting.banks.store'), ['bank_name' => 'Long', 'opening_balance' => 10.555])->assertSessionHasErrors('opening_balance');
        $this->post(route('accounting.banks.store'), ['bank_name' => 'Ok', 'opening_balance' => 99999999.99])->assertSessionHasNoErrors();

        $other = BankAccount::create(['bank_name' => 'C', 'opening_balance' => 0, 'is_active' => true]);
        $this->post(route('accounting.transfers.store'), [
            'from_bank_account_id' => $bank->id, 'to_bank_account_id' => $other->id, 'amount' => 99999999999999,
            'transfer_date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, AccountTransaction::count());
    }
}
