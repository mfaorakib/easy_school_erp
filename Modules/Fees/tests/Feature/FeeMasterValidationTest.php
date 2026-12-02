<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeRules;
use Tests\TestCase;

/**
 * Fee structure ("fee master") form.
 *
 * Found by typing into the real form: a fee of 0 saved, a 500% percentage fine
 * saved, the same group + type + class could be defined twice (billing every
 * student twice), and an amount of 99999999999999 died with a 500.
 */
class FeeMasterValidationTest extends TestCase
{
    use RefreshDatabase;

    private FeeGroup $group;

    private FeeType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->group = FeeGroup::create(['name' => 'Monthly', 'is_active' => true]);
        $this->type = FeeType::create(['name' => 'Tuition', 'is_active' => true]);
    }

    /** @param array<string,mixed> $over */
    private function payload(array $over = []): array
    {
        return $over + [
            'fee_group_id' => $this->group->id,
            'fee_type_id' => $this->type->id,
            'amount' => 500,
            'fine_type' => 'none',
        ];
    }

    public function test_a_valid_fee_saves(): void
    {
        $this->post('/fees/masters', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, FeeMaster::count());
    }

    public function test_a_zero_or_negative_amount_is_rejected(): void
    {
        $this->post('/fees/masters', $this->payload(['amount' => 0]))->assertSessionHasErrors('amount');
        $this->post('/fees/masters', $this->payload(['amount' => -10]))->assertSessionHasErrors('amount');

        $this->assertSame(0, FeeMaster::count());
    }

    public function test_an_absurd_amount_is_a_validation_error_not_a_500(): void
    {
        $this->post('/fees/masters', $this->payload(['amount' => '99999999999999']))->assertSessionHasErrors('amount');
    }

    public function test_a_percentage_fine_cannot_exceed_100(): void
    {
        // The late-fine fields are only part of the form while "Automatic late fines" is on (off by default).
        app(FeeRules::class)->setAutoLateFine(true);

        $this->post('/fees/masters', $this->payload(['fine_type' => 'percentage', 'fine_value' => 500]))
            ->assertSessionHasErrors('fine_value');

        $this->post('/fees/masters', $this->payload(['fine_type' => 'percentage', 'fine_value' => 5]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_fixed_fine_may_exceed_100(): void
    {
        app(FeeRules::class)->setAutoLateFine(true);

        $this->post('/fees/masters', $this->payload(['fine_type' => 'fixed', 'fine_value' => 500]))
            ->assertSessionHasNoErrors();
    }

    public function test_the_same_group_type_and_class_cannot_be_defined_twice(): void
    {
        $this->post('/fees/masters', $this->payload())->assertSessionHasNoErrors();
        $this->post('/fees/masters', $this->payload())->assertSessionHasErrors('fee_type_id');

        $this->assertSame(1, FeeMaster::count());
    }

    public function test_the_same_fee_for_a_different_class_is_allowed(): void
    {
        $class = $this->classAndSection()['class_id'];

        $this->post('/fees/masters', $this->payload())->assertSessionHasNoErrors();
        $this->post('/fees/masters', $this->payload(['class_id' => $class]))->assertSessionHasNoErrors();

        $this->assertSame(2, FeeMaster::count());
    }

    public function test_editing_a_fee_without_changing_its_identity_still_saves(): void
    {
        $this->post('/fees/masters', $this->payload());
        $master = FeeMaster::first();

        $this->put("/fees/masters/{$master->id}", $this->payload(['amount' => 750]))->assertSessionHasNoErrors();

        $this->assertEquals(750, $master->fresh()->amount);
    }
}
