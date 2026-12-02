<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Tests\TestCase;

/**
 * M-10: the vehicle given to a student must be one that serves the chosen route.
 * M-11: /transport/assign-vehicles/create answered 404 (the form lived inline on the list).
 * VAL-1: a note longer than its column was a 500.
 */
class TransportBugsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_the_assign_vehicles_create_page_exists(): void
    {
        $this->get('/transport/assign-vehicles/create')->assertOk();

        TransportRoute::create(['name' => 'North', 'fare' => 1, 'is_active' => true]);
        Vehicle::create(['vehicle_no' => 'B-1', 'is_active' => true]);
        $this->get('/transport/assign-vehicles/create')->assertOk()->assertSee('B-1');
    }

    public function test_vehicles_can_be_assigned_to_a_route_and_replaced(): void
    {
        $route = TransportRoute::create(['name' => 'North', 'fare' => 1, 'is_active' => true]);
        $a = Vehicle::create(['vehicle_no' => 'A-1', 'is_active' => true]);
        $b = Vehicle::create(['vehicle_no' => 'B-1', 'is_active' => true]);

        $this->post('/transport/assign-vehicles', ['transport_route_id' => $route->id, 'vehicles' => [$a->id, $b->id]])
            ->assertRedirect(route('transport.assign-vehicles.index'));
        $this->assertSame(2, $route->vehicles()->count());

        $this->put(route('transport.assign-vehicles.update', $route), ['vehicles' => [$b->id]])->assertSessionHasNoErrors();
        $this->assertSame([$b->id], $route->vehicles()->pluck('vehicles.id')->all());
    }

    public function test_a_vehicle_that_does_not_serve_the_route_is_refused(): void
    {
        $north = TransportRoute::create(['name' => 'North', 'fare' => 1, 'is_active' => true]);
        $south = TransportRoute::create(['name' => 'South', 'fare' => 1, 'is_active' => true]);
        $bus = Vehicle::create(['vehicle_no' => 'BUS-1', 'capacity' => 5, 'is_active' => true]);
        $north->vehicles()->attach($bus);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Anika'] + $this->classAndSection());

        $this->post('/transport/students', ['student_id' => $student->id, 'transport_route_id' => $south->id, 'vehicle_id' => $bus->id])
            ->assertSessionHasErrors('vehicle_id');
        $this->assertSame(0, StudentTransport::count());

        $this->post('/transport/students', ['student_id' => $student->id, 'transport_route_id' => $north->id, 'vehicle_id' => $bus->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, StudentTransport::count());
    }

    public function test_a_student_can_ride_a_route_without_a_vehicle_and_be_edited_later(): void
    {
        $route = TransportRoute::create(['name' => 'North', 'fare' => 1, 'is_active' => true]);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Anika'] + $this->classAndSection());

        $this->post('/transport/students', ['student_id' => $student->id, 'transport_route_id' => $route->id])->assertSessionHasNoErrors();
        $row = StudentTransport::firstOrFail();

        $this->get(route('transport.students.show', $row))->assertOk()->assertSee('Anika');
        $this->get(route('transport.students.edit', $row))->assertOk();

        $other = TransportRoute::create(['name' => 'South', 'fare' => 2, 'is_active' => true]);
        $this->put(route('transport.students.update', $row), ['transport_route_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $row->fresh()->transport_route_id);
    }

    public function test_the_student_form_offers_each_vehicle_with_the_routes_it_serves(): void
    {
        $route = TransportRoute::create(['name' => 'North', 'fare' => 1, 'is_active' => true]);
        $bus = Vehicle::create(['vehicle_no' => 'BUS-7', 'is_active' => true]);
        $route->vehicles()->attach($bus);
        app(StudentAdmissionService::class)->admit(['first_name' => 'Anika'] + $this->classAndSection());

        $this->get('/transport/students/create')->assertOk()->assertSee('data-routes="'.$route->id.'"', false);
    }

    public function test_a_note_longer_than_the_column_is_a_field_error(): void
    {
        $this->post('/transport/routes', ['name' => 'R', 'fare' => 1, 'note' => str_repeat('x', 300)])->assertSessionHasErrors('note');
    }

    public function test_the_active_flag_can_be_switched_off(): void
    {
        $this->post('/transport/vehicles', ['vehicle_no' => 'V-1', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(Vehicle::firstOrFail()->is_active);
    }
}
