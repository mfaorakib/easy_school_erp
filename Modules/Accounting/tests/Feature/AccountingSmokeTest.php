<?php

namespace Modules\Accounting\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;
use Tests\TestCase;

/** Every index / create / show / edit page of the module renders for a super-admin (Blade errors are otherwise invisible). */
class AccountingSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $incomeHead = AccountHead::create(['name' => 'Donations', 'type' => 'income', 'is_active' => true]);
        $expenseHead = AccountHead::create(['name' => 'Repairs', 'type' => 'expense', 'is_active' => true]);
        $bank = BankAccount::create(['bank_name' => 'Sonali', 'account_number' => '123', 'opening_balance' => 1000, 'is_active' => true]);
        $other = BankAccount::create(['bank_name' => 'Janata', 'opening_balance' => 0, 'is_active' => true]);
        $income = AccountTransaction::create(['type' => 'income', 'account_head_id' => $incomeHead->id, 'bank_account_id' => $bank->id, 'title' => 'Gift', 'amount' => 50, 'transaction_date' => now()->toDateString(), 'payment_method' => 'bank']);
        $expense = AccountTransaction::create(['type' => 'expense', 'account_head_id' => $expenseHead->id, 'title' => 'Paint', 'amount' => 20, 'transaction_date' => now()->toDateString(), 'payment_method' => 'cash']);
        $auto = app(AccountingService::class)->postFromSource('fees', 1, 'income', 'Tuition Fees', 10, now()->toDateString());
        $transfer = AccountTransfer::create(['from_bank_account_id' => $bank->id, 'to_bank_account_id' => $other->id, 'amount' => 5, 'transfer_date' => now()->toDateString()]);

        $pages = [
            route('accounting.heads.index'), route('accounting.heads.index', ['trashed' => 1]), route('accounting.heads.create'),
            route('accounting.heads.show', $incomeHead), route('accounting.heads.edit', $incomeHead),
            route('accounting.banks.index'), route('accounting.banks.index', ['trashed' => 1]), route('accounting.banks.create'),
            route('accounting.banks.show', $bank), route('accounting.banks.edit', $bank),
            route('accounting.transactions.index', ['type' => 'income']), route('accounting.transactions.index', ['type' => 'expense', 'trashed' => 1]),
            route('accounting.transactions.create', ['type' => 'income']), route('accounting.transactions.create', ['type' => 'expense']),
            route('accounting.transactions.show', $income), route('accounting.transactions.show', $expense), route('accounting.transactions.show', $auto),
            route('accounting.transactions.edit', $income), route('accounting.transactions.edit', $expense),
            route('accounting.transfers.index'), route('accounting.transfers.index', ['trashed' => 1]), route('accounting.transfers.create'),
            route('accounting.transfers.show', $transfer), route('accounting.transfers.edit', $transfer),
            route('accounting.summary'), route('accounting.summary', ['academic_year_id' => 'all', 'from' => '2026-01-01', 'to' => '2026-12-31']),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }
    }
}
