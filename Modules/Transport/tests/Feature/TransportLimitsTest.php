<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Oversized numbers on the vehicle and route forms died with a 500. */
class TransportLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_an_oversized_vehicle_capacity_is_a_field_error(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'V-1', 'capacity' => 99999999999])->assertSessionHasErrors('capacity');
    }

    public function test_a_normal_vehicle_saves(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'V-2', 'capacity' => 40])->assertSessionHasNoErrors();
    }

    public function test_an_oversized_route_fare_is_a_field_error(): void
    {
        $this->post('/transport/routes', ['name' => 'R-1', 'fare' => 99999999999])->assertSessionHasErrors('fare');
    }

    public function test_a_normal_route_saves(): void
    {
        $this->post('/transport/routes', ['name' => 'R-2', 'fare' => 400])->assertSessionHasNoErrors();
    }
}
