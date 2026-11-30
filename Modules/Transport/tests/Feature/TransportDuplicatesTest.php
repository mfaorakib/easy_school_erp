<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Tests\TestCase;

/** Found in the browser: the same vehicle number and route name could be entered twice. */
class TransportDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_vehicle_number_cannot_be_used_twice(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'BUS-1'])->assertSessionHasNoErrors();
        $this->post('/transport/vehicles', ['vehicle_no' => 'BUS-1'])->assertSessionHasErrors('vehicle_no');

        $this->assertSame(1, Vehicle::count());
    }

    public function test_a_vehicle_can_be_saved_again_without_renumbering_it(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'BUS-1']);
        $bus = Vehicle::first();

        $this->put("/transport/vehicles/{$bus->id}", ['vehicle_no' => 'BUS-1', 'model' => 'Hino'])->assertSessionHasNoErrors();
    }

    public function test_a_route_name_cannot_be_used_twice(): void
    {
        $this->post('/transport/routes', ['name' => 'North', 'fare' => 400])->assertSessionHasNoErrors();
        $this->post('/transport/routes', ['name' => 'North', 'fare' => 500])->assertSessionHasErrors('name');

        $this->assertSame(1, TransportRoute::count());
    }

    public function test_a_driver_phone_must_be_a_phone_number(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'BUS-2', 'driver_phone' => 'abc'])->assertSessionHasErrors('driver_phone');
    }
}
