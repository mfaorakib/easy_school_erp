<?php

namespace Modules\Leave\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Tests\TestCase;

/** Leave types on the shared kit, plus QA HR-1 / VAL-1 (no duplicate names, days between 1 and 366). */
class LeaveTypeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_names_must_be_unique_and_days_sane(): void
    {
        $this->post(route('leave.types.store'), ['name' => 'Sick', 'days_allowed' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $sick = LeaveType::firstOrFail();

        $this->post(route('leave.types.store'), ['name' => 'sick', 'days_allowed' => 10])->assertSessionHasErrors('name');   // duplicate (any case)

        foreach ([0, -3, 1000, 99999999999, 'abc'] as $bad) {
            $this->post(route('leave.types.store'), ['name' => 'Odd '.$bad, 'days_allowed' => $bad])->assertSessionHasErrors('days_allowed');
        }
        $this->assertSame(1, LeaveType::count());

        $this->post(route('leave.types.store'), ['name' => 'Long', 'days_allowed' => 366])->assertSessionHasNoErrors();

        // Editing keeps its own name.
        $this->put(route('leave.types.update', $sick), ['name' => 'Sick', 'days_allowed' => 12, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(12, $sick->fresh()->days_allowed);

        // …but cannot take another type's name; a trashed type's name stays taken.
        $this->put(route('leave.types.update', $sick), ['name' => 'Long', 'days_allowed' => 12])->assertSessionHasErrors('name');
        $long = LeaveType::where('name', 'Long')->firstOrFail();
        $this->delete(route('leave.types.destroy', $long));
        $this->post(route('leave.types.store'), ['name' => 'Long', 'days_allowed' => 5])->assertSessionHasErrors('name');
    }

    public function test_the_students_checkbox_is_saved_and_filters_what_a_student_may_pick(): void
    {
        $this->post(route('leave.types.store'), ['name' => 'Sick', 'days_allowed' => 10, 'is_active' => 1, 'for_students' => 1]);
        $this->post(route('leave.types.store'), ['name' => 'Maternity', 'days_allowed' => 90, 'is_active' => 1]);   // box unticked

        $this->assertTrue(LeaveType::where('name', 'Sick')->value('for_students'));
        $this->assertFalse(LeaveType::where('name', 'Maternity')->value('for_students'));
        $this->assertSame(['Sick'], LeaveType::forStudents()->pluck('name')->all());
    }

    public function test_the_trash_lifecycle_the_in_use_guard_and_the_pages(): void
    {
        $t = LeaveType::create(['name' => 'Casual', 'days_allowed' => 10, 'is_active' => true]);
        $spare = LeaveType::create(['name' => 'Spare', 'days_allowed' => 3, 'is_active' => true]);

        $this->get(route('leave.types.index'))->assertOk();
        $this->get(route('leave.types.create'))->assertOk();
        $this->get(route('leave.types.show', $t))->assertOk()->assertSee('Casual');
        $this->get(route('leave.types.edit', $t))->assertOk();

        // Used by an application: switched off, not removed.
        $staff = app(StaffService::class)->create(['first_name' => 'A', 'role' => 'teacher', 'mobile' => '01711000777', 'is_active' => true]);
        LeaveApplication::create(['staff_id' => $staff->id, 'leave_type_id' => $t->id, 'from_date' => now()->addDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(), 'days' => 1, 'status' => 'pending']);
        $this->delete(route('leave.types.destroy', $t))->assertSessionHas('error');
        $this->post(route('leave.types.bulk'), ['action' => 'delete', 'ids' => [$t->id]]);
        $this->assertNotSoftDeleted($t);

        $this->delete(route('leave.types.destroy', $spare))->assertRedirect();
        $this->assertSoftDeleted($spare);
        $this->get(route('leave.types.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('types', fn ($p) => $p->total() === 1 && $p->first()->is($spare));
        $this->post(route('leave.types.restore', $spare->id));
        $this->assertNotSoftDeleted($spare);
        $this->delete(route('leave.types.force', $spare->id))->assertSessionHas('error');
        $this->delete(route('leave.types.destroy', $spare));
        $this->delete(route('leave.types.force', $spare->id))->assertSessionHas('status');
        $this->assertNull(LeaveType::withTrashed()->find($spare->id));
    }

    public function test_the_list_is_paginated_and_numbered_and_guarded_by_its_permission(): void
    {
        foreach (range(1, 12) as $i) {
            LeaveType::create(['name' => sprintf('Type %02d', $i), 'days_allowed' => $i, 'is_active' => true]);
        }

        $this->get(route('leave.types.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Type 11')->assertDontSee('Type 01')->assertSee('Showing 11–12 of 12');

        $this->actingAsRole('teacher');
        $this->get(route('leave.types.index'))->assertForbidden();
        $this->delete(route('leave.types.destroy', LeaveType::first()))->assertForbidden();
    }
}
