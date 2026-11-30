<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeService;
use Tests\TestCase;

/**
 * Collecting a payment.
 *
 * Found by typing into the real form: `fine` and `discount` had no ceiling, so
 * a typo such as 99999999999 reached the decimal(12,2) column and died with a
 * 500 instead of a field error.
 */
class FeeCollectLimitsTest extends TestCase
{
    use RefreshDatabase;

    private FeeAssignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Payer'] + $placement);

        $master = FeeMaster::create([
            'fee_group_id' => FeeGroup::create(['name' => 'Monthly', 'is_active' => true])->id,
            'fee_type_id' => FeeType::create(['name' => 'Tuition', 'is_active' => true])->id,
            'class_id' => $placement['class_id'],
            'amount' => 1000,
            'fine_type' => 'none',
        ]);

        $this->assignment = app(FeeService::class)->assignToStudent($master, $student->id);
    }

    /** @param array<string,mixed> $over */
    private function payment(array $over = []): array
    {
        return $over + [
            'fee_assignment_id' => $this->assignment->id,
            'amount' => 100, 'method' => 'Cash', 'paid_on' => date('Y-m-d'),
        ];
    }

    public function test_a_normal_payment_is_recorded(): void
    {
        $this->post('/fees/collect', $this->payment())->assertSessionHasNoErrors();

        $this->assertSame(1, FeePayment::count());
    }

    public function test_a_fine_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/fees/collect', $this->payment(['fine' => 99999999999]))->assertSessionHasErrors('fine');

        $this->assertSame(0, FeePayment::count());
    }

    public function test_a_discount_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/fees/collect', $this->payment(['discount' => 99999999999]))->assertSessionHasErrors('discount');

        $this->assertSame(0, FeePayment::count());
    }

    public function test_a_negative_fine_is_rejected(): void
    {
        $this->post('/fees/collect', $this->payment(['fine' => -5]))->assertSessionHasErrors('fine');
    }
}
