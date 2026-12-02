<?php

namespace Modules\HumanResource\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Tests\TestCase;

/**
 * Designations and departments on the shared kit (trash/restore/force/bulk/pagination/serial),
 * and QA HR-1: no duplicate names.
 */
class DesignationDepartmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @return array<string, array{0:string,1:class-string,2:string,3:string}> */
    private static function resources(): array
    {
        return [
            'designations' => ['designations', Designation::class, 'title', 'designations'],
            'departments' => ['departments', Department::class, 'name', 'departments'],
        ];
    }

    private function exercise(string $route, string $model, string $field, string $viewVar): void
    {
        // ---- create + duplicate name (case-insensitive, and the trash counts too)
        $this->post(route("hr.$route.store"), [$field => 'Head', 'is_active' => 1])->assertSessionHasNoErrors();
        $a = $model::firstOrFail();
        $this->post(route("hr.$route.store"), [$field => 'head', 'is_active' => 1])->assertSessionHasErrors($field);
        $this->assertSame(1, $model::count());

        $this->delete(route("hr.$route.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->post(route("hr.$route.store"), [$field => 'Head'])->assertSessionHasErrors($field);   // trashed one still counts

        // ---- trash tab, restore, force
        $this->get(route("hr.$route.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($viewVar, fn ($p) => $p->total() === 1 && $p->first()->is($a));
        $this->post(route("hr.$route.restore", $a->id));
        $this->assertNotSoftDeleted($a);
        $this->delete(route("hr.$route.force", $a->id))->assertSessionHas('error');
        $this->delete(route("hr.$route.destroy", $a));
        $this->delete(route("hr.$route.force", $a->id))->assertSessionHas('status');
        $this->assertNull($model::withTrashed()->find($a->id));

        // ---- edit keeps its own name; show page; pages
        $b = $model::create([$field => 'Second', 'is_active' => true]);
        $this->put(route("hr.$route.update", $b), [$field => 'Second', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put(route("hr.$route.update", $b), [$field => 'Second'])->assertSessionHasNoErrors();
        $this->assertFalse($b->fresh()->is_active);   // unticked checkbox = inactive
        $this->get(route("hr.$route.show", $b))->assertOk()->assertSee('Second');
        $this->get(route("hr.$route.edit", $b))->assertOk();
        $this->get(route("hr.$route.create"))->assertOk();

        // ---- bulk
        $c = $model::create([$field => 'Third', 'is_active' => true]);
        $this->post(route("hr.$route.bulk"), ['action' => 'delete', 'ids' => [$b->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route("hr.$route.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("hr.$route.bulk"), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($model::withTrashed()->find($c->id));
    }

    public function test_designations_and_departments_follow_the_trash_contract(): void
    {
        foreach (self::resources() as [$route, $model, $field, $viewVar]) {
            $this->exercise($route, $model, $field, $viewVar);
        }
    }

    public function test_a_designation_or_department_in_use_cannot_be_deleted_and_lists_are_numbered(): void
    {
        $d = Designation::create(['title' => 'Teacher', 'is_active' => true]);
        $p = Department::create(['name' => 'Science', 'is_active' => true]);
        $s = app(StaffService::class)->create(['first_name' => 'Ann', 'role' => 'teacher', 'mobile' => '01712121212', 'is_active' => true]);
        $s->update(['designation_id' => $d->id, 'department_id' => $p->id]);

        $this->delete(route('hr.designations.destroy', $d))->assertSessionHas('error');
        $this->delete(route('hr.departments.destroy', $p))->assertSessionHas('error');
        $this->post(route('hr.designations.bulk'), ['action' => 'delete', 'ids' => [$d->id]]);
        $this->assertNotSoftDeleted($d);
        $this->assertNotSoftDeleted($p);

        foreach (range(1, 12) as $i) {
            Department::create(['name' => sprintf('Dept %02d', $i), 'is_active' => true]);
        }
        $this->get(route('hr.departments.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–13 of 13');

        // The staff form offers them as searchable selects.
        $this->get(route('hr.staff.edit', $s))->assertOk()->assertSee('Teacher')->assertSee('Science');
    }

    public function test_hr_view_alone_cannot_delete(): void
    {
        $d = Designation::create(['title' => 'Clerk', 'is_active' => true]);
        $this->actingAsRole('teacher');

        $this->delete(route('hr.designations.destroy', $d))->assertForbidden();
        $this->post(route('hr.designations.restore', $d->id))->assertForbidden();
        $this->delete(route('hr.designations.force', $d->id))->assertForbidden();
    }
}
