<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Tests\TestCase;

/** Every index / create / show / edit page renders for a super-admin (Blade errors are otherwise invisible). */
class TransportSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_transport_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $route = TransportRoute::create(['name' => 'North', 'fare' => 400, 'start_point' => 'A', 'end_point' => 'B', 'is_active' => true]);
        $bus = Vehicle::create(['vehicle_no' => 'BUS-1', 'driver_name' => 'Karim', 'capacity' => 20, 'is_active' => true]);
        $route->vehicles()->attach($bus);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rafi'] + $this->classAndSection());
        $row = StudentTransport::create(['student_id' => $student->id, 'transport_route_id' => $route->id, 'vehicle_id' => $bus->id]);

        $pages = [
            route('transport.routes.index'), route('transport.routes.index', ['trashed' => 1]), route('transport.routes.create'),
            route('transport.routes.show', $route), route('transport.routes.edit', $route),
            route('transport.vehicles.index'), route('transport.vehicles.index', ['trashed' => 1]), route('transport.vehicles.create'),
            route('transport.vehicles.show', $bus), route('transport.vehicles.edit', $bus),
            route('transport.assign-vehicles.index'), route('transport.assign-vehicles.create'), route('transport.assign-vehicles.edit', $route),
            route('transport.students.index'), route('transport.students.index', ['trashed' => 1]), route('transport.students.create'),
            route('transport.students.show', $row), route('transport.students.edit', $row),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('transport.routes.show', $route))->assertSee('BUS-1')->assertSee('Rafi');
        $this->get(route('transport.vehicles.show', $bus))->assertSee('North')->assertSee('Rafi');
    }
}
