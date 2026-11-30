<?php

namespace Modules\Behaviour\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A behaviour type's points (decimal 6,2) died with a 500 when typed too large. */
class BehaviourPointLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_an_oversized_point_value_is_a_field_error(): void
    {
        $this->post('/behaviour/types', ['title' => 'Huge', 'point' => 99999999999])->assertSessionHasErrors('point');
    }

    public function test_negative_points_are_still_allowed(): void
    {
        $this->post('/behaviour/types', ['title' => 'Late', 'point' => -2])->assertSessionHasNoErrors();
    }

    public function test_a_behaviour_type_title_cannot_be_used_twice(): void
    {
        $this->post('/behaviour/types', ['title' => 'Helpful', 'point' => 5])->assertSessionHasNoErrors();
        $this->post('/behaviour/types', ['title' => 'Helpful', 'point' => 3])->assertSessionHasErrors('title');
    }
}
