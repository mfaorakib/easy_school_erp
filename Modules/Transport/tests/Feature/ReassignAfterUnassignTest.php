<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Tests\TestCase;

/**
 * Putting students on a bus.
 *
 * Found in the browser: taking a student off transport and putting them back
 * returned a 500 (duplicate key), and a two-seat bus accepted a third student.
 */
class ReassignAfterUnassignTest extends TestCase
{
    use RefreshDatabase;

    private TransportRoute $route;

    private Vehicle $bus;

    /** @var array<int,int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->route = TransportRoute::create(['name' => 'North', 'fare' => 400, 'is_active' => true]);
        $this->bus = Vehicle::create(['vehicle_no' => 'BUS-1', 'capacity' => 2, 'is_active' => true]);
        $this->route->vehicles()->attach($this->bus);   // a seat can only be on a vehicle that serves the route

        $placement = $this->classAndSection();
        foreach (['One', 'Two', 'Three'] as $name) {
            $this->students[] = app(StudentAdmissionService::class)->admit(['first_name' => $name] + $placement)->id;
        }
    }

    private function assign(int $student)
    {
        return $this->post('/transport/students', [
            'student_id' => $student, 'transport_route_id' => $this->route->id, 'vehicle_id' => $this->bus->id,
        ]);
    }

    public function test_a_student_taken_off_transport_can_be_put_back(): void
    {
        $this->assign($this->students[0])->assertSessionHasNoErrors();
        $this->post('/transport/students/unassign', ['student_id' => $this->students[0]]);
        $this->assertSame(0, StudentTransport::count());

        $this->assign($this->students[0])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, StudentTransport::count());
        $this->assertSame(1, StudentTransport::withTrashed()->count(), 'the old row is restored, not duplicated');
    }

    public function test_a_full_bus_refuses_another_student(): void
    {
        $this->assign($this->students[0]);
        $this->assign($this->students[1]);

        $this->assign($this->students[2])->assertSessionHasErrors();

        $this->assertSame(2, StudentTransport::count());
    }

    public function test_a_student_already_on_a_full_bus_can_be_saved_again(): void
    {
        $this->assign($this->students[0]);
        $this->assign($this->students[1]);

        $this->assign($this->students[0])->assertSessionHasNoErrors();

        $this->assertSame(2, StudentTransport::count());
    }

    public function test_a_seat_frees_up_when_a_student_is_removed(): void
    {
        $this->assign($this->students[0]);
        $this->assign($this->students[1]);
        $this->post('/transport/students/unassign', ['student_id' => $this->students[1]]);

        $this->assign($this->students[2])->assertSessionHasNoErrors();

        $this->assertSame(2, StudentTransport::count());
    }
}
