<?php

namespace Modules\GuardianPortal\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeService;
use Modules\Settings\Models\PaymentMethod;
use Tests\TestCase;

/**
 * Paying a fee online.
 *
 * Found in the browser: the "Pay Now" form carries the amount in a hidden
 * field. Editing it to 999999 on a 280 balance created an intent for 999999,
 * and confirming that intent recorded a 999999 receipt and posted it to the
 * ledger, because the over-payment check lived only on the office's own
 * collect screen.
 */
class OnlinePaymentAmountTest extends TestCase
{
    use RefreshDatabase;

    private FeeAssignment $assignment;

    private User $guardianUser;

    private PaymentMethod $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit([
            'first_name' => 'Payer',
            'guardian_name' => 'Parent One',
            'guardian_mobile' => '01711000001',
        ] + $placement);

        $master = FeeMaster::create([
            'fee_group_id' => FeeGroup::create(['name' => 'Monthly', 'is_active' => true])->id,
            'fee_type_id' => FeeType::create(['name' => 'Tuition', 'is_active' => true])->id,
            'class_id' => $placement['class_id'],
            'amount' => 280,
            'fine_type' => 'none',
        ]);

        $this->assignment = app(FeeService::class)->assignToStudent($master, $student->id);
        $this->guardianUser = $student->fresh()->guardian->user;
        $this->method = PaymentMethod::create(['name' => 'Cash', 'driver' => 'manual', 'is_active' => true, 'position' => 1]);
    }

    private function start(array $over = [])
    {
        $this->actingAs($this->guardianUser);

        return $this->post('/portal/pay/start', $over + [
            'fee_assignment_id' => $this->assignment->id,
            'payment_method_id' => $this->method->id,
            'amount' => 280,
        ]);
    }

    public function test_paying_the_exact_balance_starts_a_checkout(): void
    {
        $this->start()->assertRedirect();

        $this->assertSame(280.0, (float) FeePaymentIntent::sole()->amount);
    }

    public function test_an_amount_above_the_balance_is_refused_and_no_intent_is_created(): void
    {
        $this->start(['amount' => 999999])->assertSessionHas('error');

        $this->assertSame(0, FeePaymentIntent::count());
    }

    public function test_a_smaller_amount_is_still_allowed(): void
    {
        $this->start(['amount' => 100])->assertRedirect();

        $this->assertSame(100.0, (float) FeePaymentIntent::sole()->amount);
    }

    public function test_leaving_the_amount_out_pays_the_balance(): void
    {
        $this->start(['amount' => null])->assertRedirect();

        $this->assertSame(280.0, (float) FeePaymentIntent::sole()->amount);
    }

    public function test_nothing_can_be_started_once_the_fee_is_paid(): void
    {
        app(FeeService::class)->collect($this->assignment, ['amount' => 280, 'method' => 'Cash']);

        $this->start()->assertSessionHas('error');

        $this->assertSame(0, FeePaymentIntent::count());
    }

    public function test_confirming_an_intent_that_outgrew_the_balance_is_refused(): void
    {
        // The guardian starts a 280 payment, then the office collects 200 in cash.
        $this->start()->assertRedirect();
        $intent = FeePaymentIntent::sole();
        $intent->update(['gateway_reference' => 'TXN-1']);
        app(FeeService::class)->collect($this->assignment, ['amount' => 200, 'method' => 'Cash']);

        $this->actingAsRole('super-admin');
        $this->post("/fees/intents/{$intent->id}/confirm")->assertSessionHas('error');

        $this->assertSame(1, FeePayment::count());
        $this->assertTrue($intent->fresh()->isPending());
    }

    public function test_a_bank_or_mobile_intent_without_a_reference_cannot_be_confirmed(): void
    {
        // Money by bank or mobile banking is only traceable through its transaction reference.
        $bank = PaymentMethod::create(['name' => 'Bank Transfer', 'driver' => 'manual', 'is_active' => true, 'position' => 2]);

        $this->start(['payment_method_id' => $bank->id])->assertRedirect();
        $intent = FeePaymentIntent::sole();

        $this->actingAsRole('super-admin');
        $this->post("/fees/intents/{$intent->id}/confirm")->assertSessionHas('error');

        $this->assertSame(0, FeePayment::count());
    }

    public function test_a_cash_intent_needs_no_reference_to_be_confirmed(): void
    {
        // Cash has no transaction to quote (QA A-5/A-6), so asking for one would block every cash payment.
        $this->start()->assertRedirect();
        $intent = FeePaymentIntent::sole();

        $this->actingAsRole('super-admin');
        $this->post("/fees/intents/{$intent->id}/confirm")->assertSessionHas('status');

        $this->assertSame(1, FeePayment::count());
    }

    public function test_a_matching_intent_with_a_reference_is_confirmed(): void
    {
        $this->start()->assertRedirect();
        $intent = FeePaymentIntent::sole();
        $intent->update(['gateway_reference' => 'TXN-2']);

        $this->actingAsRole('super-admin');
        $this->post("/fees/intents/{$intent->id}/confirm")->assertSessionHasNoErrors();

        $this->assertSame(280.0, (float) FeePayment::sole()->amount);
    }
}
