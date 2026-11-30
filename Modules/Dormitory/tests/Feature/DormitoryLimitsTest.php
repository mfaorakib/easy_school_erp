<?php

namespace Modules\Dormitory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Dormitory\Models\Dormitory;
use Tests\TestCase;

/** An oversized room capacity or cost died with a 500. */
class DormitoryLimitsTest extends TestCase
{
    use RefreshDatabase;

    private Dormitory $hall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->hall = Dormitory::create(['name' => 'Hall', 'is_active' => true]);
    }

    public function test_an_oversized_capacity_is_a_field_error(): void
    {
        $this->post('/dormitory/rooms', ['dormitory_id' => $this->hall->id, 'room_no' => '1', 'capacity' => 99999999999])->assertSessionHasErrors('capacity');
    }

    public function test_an_oversized_cost_is_a_field_error(): void
    {
        $this->post('/dormitory/rooms', ['dormitory_id' => $this->hall->id, 'room_no' => '2', 'capacity' => 2, 'cost' => 99999999999])->assertSessionHasErrors('cost');
    }

    public function test_a_normal_room_saves(): void
    {
        $this->post('/dormitory/rooms', ['dormitory_id' => $this->hall->id, 'room_no' => '3', 'capacity' => 4, 'cost' => 1500])->assertSessionHasNoErrors();
    }
}
