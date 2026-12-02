<?php

namespace Modules\Accounting\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/**
 * QA A-1 (critical): an expense, a payroll payment by bank and a bank transfer were
 * all accepted with the bank balance far below the amount (−50,09,000 in the report).
 * One rule — AccountingService::assertNoOverdraft() — now guards every path.
 */
class BankOverdraftTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $bank;

    private AccountHead $expenseHead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->bank = BankAccount::create(['bank_name' => 'Sonali', 'opening_balance' => 1000, 'is_active' => true]);
        $this->expenseHead = AccountHead::create(['name' => 'Repairs', 'type' => 'expense', 'is_active' => true]);
    }

    private function expense(float|int $amount, ?int $bankId, array $extra = [])
    {
        return $this->post(route('accounting.transactions.store'), $extra + [
            'type' => 'expense', 'account_head_id' => $this->expenseHead->id, 'bank_account_id' => $bankId,
            'title' => 'Roof', 'amount' => $amount, 'transaction_date' => now()->toDateString(), 'payment_method' => 'bank',
        ]);
    }

    private function balance(): float
    {
        return app(AccountingService::class)->bankBalance($this->bank->fresh());
    }

    public function test_an_expense_larger_than_the_balance_is_refused(): void
    {
        $this->expense(5000000, $this->bank->id)->assertSessionHasErrors('amount');

        $this->assertSame(0, AccountTransaction::count());
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_an_expense_within_the_balance_is_accepted_up_to_the_last_taka(): void
    {
        $this->expense(1000, $this->bank->id)->assertSessionHasNoErrors();

        $this->assertSame(0.0, $this->balance());
        $this->expense(0.01, $this->bank->id)->assertSessionHasErrors('amount');
    }

    public function test_a_cash_expense_does_not_touch_any_bank_so_it_is_not_checked(): void
    {
        $this->expense(5000000, null, ['payment_method' => 'cash'])->assertSessionHasNoErrors();

        $this->assertSame(1, AccountTransaction::count());
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_editing_an_expense_upwards_past_the_balance_is_refused(): void
    {
        $this->expense(600, $this->bank->id)->assertSessionHasNoErrors();
        $tx = AccountTransaction::first();

        $this->put(route('accounting.transactions.update', $tx), [
            'type' => 'expense', 'account_head_id' => $this->expenseHead->id, 'bank_account_id' => $this->bank->id,
            'title' => 'Roof', 'amount' => 1200, 'transaction_date' => now()->toDateString(), 'payment_method' => 'bank',
        ])->assertSessionHasErrors('amount');
        $this->assertEquals(600, $tx->fresh()->amount);

        $this->put(route('accounting.transactions.update', $tx), [
            'type' => 'expense', 'account_head_id' => $this->expenseHead->id, 'bank_account_id' => $this->bank->id,
            'title' => 'Roof', 'amount' => 1000, 'transaction_date' => now()->toDateString(), 'payment_method' => 'bank',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $tx->fresh()->amount);
    }

    public function test_a_transfer_larger_than_the_source_balance_is_refused(): void
    {
        $other = BankAccount::create(['bank_name' => 'Janata', 'opening_balance' => 0, 'is_active' => true]);

        $this->post(route('accounting.transfers.store'), [
            'from_bank_account_id' => $this->bank->id, 'to_bank_account_id' => $other->id,
            'amount' => 1000.01, 'transfer_date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, AccountTransfer::count());
    }

    public function test_a_transfer_to_a_future_date_or_with_an_absurd_amount_is_refused(): void
    {
        $other = BankAccount::create(['bank_name' => 'Janata', 'opening_balance' => 0, 'is_active' => true]);
        $base = ['from_bank_account_id' => $this->bank->id, 'to_bank_account_id' => $other->id, 'amount' => 10, 'transfer_date' => now()->toDateString()];

        $this->post(route('accounting.transfers.store'), ['transfer_date' => now()->addDays(3)->toDateString()] + $base)->assertSessionHasErrors('transfer_date');
        $this->post(route('accounting.transfers.store'), ['amount' => 99999999999] + $base)->assertSessionHasErrors('amount');
        $this->post(route('accounting.transfers.store'), $base)->assertSessionHasNoErrors();
    }

    // --- payroll paid by bank (the second path of the same bug) ---------------

    private function payslip(float $net): Payslip
    {
        $user = User::create(['name' => 'Pay Staff', 'username' => 'pay-staff', 'password' => bcrypt('x'), 'is_active' => true]);
        $staff = Staff::create(['user_id' => $user->id, 'first_name' => 'Pay', 'basic_salary' => $net, 'is_active' => true]);
        $template = SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => $net, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($staff->id, $template->id);

        return app(PayrollService::class)->generateFor($staff->id, now()->format('Y-m'));
    }

    public function test_a_payroll_payment_by_bank_is_refused_when_the_account_cannot_cover_it(): void
    {
        $payslip = $this->payslip(34500);

        $this->post(route('payroll.payslips.pay', $payslip), ['payment_method' => 'bank', 'bank_account_id' => $this->bank->id])
            ->assertSessionHasErrors('bank_account_id');

        $this->assertSame('generated', $payslip->fresh()->status);
        $this->assertSame(0, AccountTransaction::count());
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_a_payroll_payment_by_bank_within_the_balance_goes_through(): void
    {
        $payslip = $this->payslip(800);

        $this->post(route('payroll.payslips.pay', $payslip), ['payment_method' => 'bank', 'bank_account_id' => $this->bank->id])
            ->assertSessionHasNoErrors();

        $this->assertSame('paid', $payslip->fresh()->status);
        $this->assertSame(200.0, $this->balance());
    }

    public function test_a_payroll_payment_by_bank_must_name_the_account_and_by_cash_needs_none(): void
    {
        $payslip = $this->payslip(34500);

        $this->post(route('payroll.payslips.pay', $payslip), ['payment_method' => 'bank'])->assertSessionHasErrors('bank_account_id');
        $this->post(route('payroll.payslips.pay', $payslip), ['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $payslip->fresh()->status);
    }

    public function test_a_bulk_bank_payment_that_the_account_cannot_cover_pays_nobody(): void
    {
        $first = $this->payslip(600);
        $user = User::create(['name' => 'Second', 'username' => 'second', 'password' => bcrypt('x'), 'is_active' => true]);
        $staff = Staff::create(['user_id' => $user->id, 'first_name' => 'Second', 'basic_salary' => 600, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($staff->id, SalaryTemplate::first()->id);
        $second = app(PayrollService::class)->generateFor($staff->id, now()->format('Y-m'));

        $this->post(route('payroll.payslips.bulkPay'), [
            'ids' => [$first->id, $second->id], 'payment_method' => 'bank', 'bank_account_id' => $this->bank->id,
        ])->assertSessionHasErrors('bank_account_id');

        $this->assertSame('generated', $first->fresh()->status);
        $this->assertSame('generated', $second->fresh()->status);
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_a_salary_advance_is_not_blocked_by_a_bank_it_does_not_use(): void
    {
        // Advances post as cash; the overdraft rule must not reach them.
        $payslip = $this->payslip(5000);
        $advance = SalaryAdvance::create([
            'staff_id' => $payslip->staff_id, 'amount' => 1000, 'status' => 'pending', 'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        $this->post(route('payroll.advances.review', $advance), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $advance->fresh()->status);
    }
}
