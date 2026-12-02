<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/**
 * Money rows: collecting (QA F-1, A-5/A-6) and voiding / restoring a payment without ever
 * corrupting what the student owes or what the books say.
 */
class FeesLedgerTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @param array<string,mixed> $over */
    private function form(FeeAssignment $a, float $amount, array $over = []): array
    {
        return $over + [
            'fee_assignment_id' => $a->id, 'amount' => $amount, 'method' => 'Cash',
            'paid_on' => date('Y-m-d'), 'idempotency_key' => (string) Str::uuid(),
        ];
    }

    private function due(FeeAssignment $a): float
    {
        return (float) app(FeeService::class)->balance(FeeAssignment::find($a->id))['due'];
    }

    private function books(FeePayment $p): ?AccountTransaction
    {
        return AccountTransaction::allYears()->withTrashed()->where('source_module', 'fees')->where('source_id', $p->id)->first();
    }

    public function test_f1_two_real_instalments_of_the_same_size_on_the_same_day_are_both_recorded(): void
    {
        $a = $this->assignment(2000);

        $this->post('/fees/collect', $this->form($a, 1000))->assertSessionHasNoErrors();
        $this->post('/fees/collect', $this->form($a, 1000))->assertSessionHasNoErrors();

        $this->assertSame(2, FeePayment::count());
        $this->assertSame(0.0, $this->due($a));
        $this->assertSame('paid', FeeAssignment::find($a->id)->status);
    }

    public function test_f1_only_a_double_click_with_the_same_form_token_is_collapsed(): void
    {
        $a = $this->assignment(1000);
        $data = $this->form($a, 1000);

        $this->post('/fees/collect', $data)->assertSessionHasNoErrors();
        $first = FeePayment::first();

        // The second click would fail the overpayment check if it were treated as a new payment.
        $this->post('/fees/collect', $data)
            ->assertRedirect(route('fees.payments.receipt', $first))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, FeePayment::count());
    }

    public function test_a5_a6_non_cash_methods_need_a_reference_and_cash_must_not_keep_one(): void
    {
        $a = $this->assignment(3000);

        $this->post('/fees/collect', $this->form($a, 100, ['method' => 'bKash']))->assertSessionHasErrors('reference');
        $this->assertSame(0, FeePayment::count());

        $this->post('/fees/collect', $this->form($a, 100, ['method' => 'bKash', 'reference' => 'TRX123']))->assertSessionHasNoErrors();
        $this->post('/fees/collect', $this->form($a, 100, ['method' => 'Cash', 'reference' => 'ignored']))->assertSessionHasNoErrors();

        $this->assertSame('TRX123', FeePayment::where('method', 'bKash')->first()->reference);
        $this->assertNull(FeePayment::where('method', 'Cash')->first()->reference);
    }

    public function test_val1_number_and_date_fields_are_bounded(): void
    {
        $a = $this->assignment(1000);

        $this->post('/fees/collect', $this->form($a, 100, ['amount' => 99999999999]))->assertSessionHasErrors('amount');
        $this->post('/fees/collect', $this->form($a, 100, ['paid_on' => date('Y-m-d', strtotime('+2 days'))]))->assertSessionHasErrors('paid_on');
        $this->assertSame(0, FeePayment::count());
    }

    public function test_voiding_a_payment_reopens_the_fee_and_removes_its_income_and_restore_reapplies_both(): void
    {
        $a = $this->assignment(1000);
        $p = $this->pay($a, 400);
        $this->assertSame(600.0, $this->due($a));
        $this->assertFalse($this->books($p)->trashed());

        $this->delete(route('fees.payments.destroy', $p), ['reason' => 'typed twice'])
            ->assertRedirect(route('fees.payments.index'));

        $this->assertSoftDeleted($p);
        $this->assertSame('typed twice', FeePayment::withTrashed()->find($p->id)->void_reason);
        $this->assertSame(1000.0, $this->due($a));
        $this->assertSame('unpaid', FeeAssignment::find($a->id)->status);
        $this->assertTrue($this->books($p)->trashed());

        // it is listed in the trash, not the active list
        $this->get(route('fees.payments.index'))->assertViewHas('payments', fn ($pg) => $pg->total() === 0);
        $this->get(route('fees.payments.index', ['trashed' => 1]))->assertViewHas('payments', fn ($pg) => $pg->total() === 1);

        $this->post(route('fees.payments.restore', $p->id))->assertSessionHas('status');

        $this->assertNotSoftDeleted($p);
        $this->assertSame(600.0, $this->due($a));
        $this->assertFalse($this->books($p)->trashed());
    }

    public function test_a_refunded_payment_cannot_be_voided_and_a_restore_that_would_overpay_is_refused(): void
    {
        $a = $this->assignment(1000);
        $refunded = $this->pay($a, 300);
        app(FeeService::class)->refund($refunded, 100, 'wrong child');

        $this->delete(route('fees.payments.destroy', $refunded))->assertSessionHas('error');
        $this->assertNotSoftDeleted($refunded);

        // void 300, collect 900 meanwhile, then bringing the 300 back would overpay
        $b = $this->assignment(1000);
        $first = $this->pay($b, 300);
        $this->delete(route('fees.payments.destroy', $first));
        $this->pay($b, 900);

        $this->post(route('fees.payments.restore', $first->id))->assertSessionHas('error');
        $this->assertSoftDeleted($first);
    }

    public function test_force_delete_only_for_a_voided_payment_and_receipt_numbers_never_collide_afterwards(): void
    {
        $a = $this->assignment(5000);
        $one = $this->pay($a, 100);
        $this->pay($a, 100);

        $this->delete(route('fees.payments.force', $one->id))->assertSessionHas('error');
        $this->assertNotNull(FeePayment::find($one->id));

        $this->delete(route('fees.payments.destroy', $one));
        $this->delete(route('fees.payments.force', $one->id))->assertSessionHas('status');
        $this->assertNull(FeePayment::withTrashed()->find($one->id));

        // the count dropped; the next receipt number must still be unused
        $next = $this->pay($a, 100);
        $this->assertSame(1, FeePayment::withTrashed()->where('receipt_no', $next->receipt_no)->count());
    }

    public function test_only_people_allowed_to_delete_can_void_a_payment(): void
    {
        $p = $this->pay($this->assignment(1000), 100);
        $this->actingAsRole('teacher');

        $this->delete(route('fees.payments.destroy', $p))->assertForbidden();
        $this->post(route('fees.payments.restore', $p->id))->assertForbidden();
        $this->delete(route('fees.payments.force', $p->id))->assertForbidden();
    }

    public function test_the_receipts_list_is_numbered_and_paginated(): void
    {
        $a = $this->assignment(10000);
        foreach (range(1, 12) as $i) {
            $this->pay($a, 10);
        }

        $this->get(route('fees.payments.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–12 of 12');
    }
}
