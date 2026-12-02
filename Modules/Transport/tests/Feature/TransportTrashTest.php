<?php

namespace Modules\Transport\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Modules\Transport\Tests\Concerns\AssertsTrashContract;
use Tests\TestCase;

/** Soft delete + Active|Trash tabs + restore + force delete + bulk, for every Transport list. */
class TransportTrashTest extends TestCase
{
    use AssertsTrashContract, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function route(string $name): TransportRoute
    {
        return TransportRoute::create(['name' => $name, 'fare' => 400, 'is_active' => true]);
    }

    private function vehicle(string $no, ?int $capacity = null): Vehicle
    {
        return Vehicle::create(['vehicle_no' => $no, 'capacity' => $capacity, 'is_active' => true]);
    }

    private function student(string $name): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->classAndSection());
    }

    private function assignment(string $name, ?Vehicle $vehicle = null): StudentTransport
    {
        $route = $this->route('R-'.$name.'-'.uniqid());
        if ($vehicle) {
            $route->vehicles()->attach($vehicle);
        }

        return StudentTransport::create([
            'student_id' => $this->student($name)->id,
            'transport_route_id' => $route->id,
            'vehicle_id' => $vehicle?->id,
        ]);
    }

    public function test_routes_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->route($n), 'transport.routes', 'routes');
    }

    public function test_vehicles_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->vehicle($n), 'transport.vehicles', 'vehicles');
    }

    public function test_student_transport_follows_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->assignment($n), 'transport.students', 'assignments');
    }

    public function test_every_list_is_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->route($n), 'transport.routes', 'routes');
    }

    public function test_vehicle_and_student_lists_are_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->vehicle($n), 'transport.vehicles', 'vehicles');
    }

    public function test_a_search_narrows_the_list(): void
    {
        $this->route('Dhanmondi');
        $this->route('Uttara');

        $this->get(route('transport.routes.index', ['q' => 'Dhan']))
            ->assertOk()->assertSee('Dhanmondi')->assertDontSee('Uttara');
    }

    public function test_deleting_without_permission_is_forbidden(): void
    {
        $this->assertDeleteNeedsPermission(fn ($n) => $this->route($n), 'transport.routes');
    }

    public function test_a_route_or_vehicle_with_students_cannot_be_deleted_forever(): void
    {
        $bus = $this->vehicle('BUS-9', 10);
        $row = $this->assignment('Kept', $bus);

        $route = $row->route;
        $route->delete();
        $this->delete(route('transport.routes.force', $route->id))->assertSessionHas('error');
        $this->assertNotNull(TransportRoute::withTrashed()->find($route->id));

        $bus->delete();
        $this->delete(route('transport.vehicles.force', $bus->id))->assertSessionHas('error');
        $this->assertNotNull(Vehicle::withTrashed()->find($bus->id));
    }

    public function test_a_trashed_name_still_blocks_a_duplicate_and_says_where_to_look(): void
    {
        $this->route('North')->delete();
        $this->vehicle('BUS-1')->delete();

        $this->post(route('transport.routes.store'), ['name' => 'North', 'fare' => 10])->assertSessionHasErrors('name');
        $this->post(route('transport.vehicles.store'), ['vehicle_no' => 'BUS-1'])->assertSessionHasErrors('vehicle_no');
        $this->assertStringContainsString('Trash', session('errors')->first('vehicle_no'));
    }

    public function test_restoring_a_student_onto_a_full_vehicle_is_refused(): void
    {
        $bus = $this->vehicle('BUS-2', 1);
        $first = $this->assignment('First', $bus);
        $first->delete();                                   // seat freed
        $second = $this->assignment('Second', $bus);        // someone else takes it

        $this->post(route('transport.students.restore', $first->id))->assertSessionHas('error');
        $this->assertSoftDeleted($first);

        $this->post(route('transport.students.bulk'), ['action' => 'restore', 'ids' => [$first->id]])->assertSessionHas('error');
        $this->assertSoftDeleted($first);

        $second->delete();                                  // the seat is free again
        $this->post(route('transport.students.restore', $first->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($first);
    }

    public function test_a_trashed_route_still_shows_its_name_on_the_student_row(): void
    {
        $row = $this->assignment('Rina');
        $row->route->delete();

        $this->get(route('transport.students.index'))->assertOk()->assertSee($row->route->name);
    }

    public function test_assigned_vehicles_can_be_cleared_from_a_route(): void
    {
        $bus = $this->vehicle('BUS-3');
        $route = $this->route('East');
        $route->vehicles()->attach($bus);

        $this->delete(route('transport.assign-vehicles.destroy', $route))->assertRedirect();

        $this->assertSame(0, $route->vehicles()->count());
        $this->assertNotNull(Vehicle::find($bus->id), 'the vehicle itself is untouched');
    }
}
