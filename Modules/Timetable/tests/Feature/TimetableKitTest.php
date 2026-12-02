<?php

namespace Modules\Timetable\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Subject;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

/**
 * UI-kit conversion of the Timetable module: soft delete + trash + pagination on periods and
 * rooms, and a builder that no longer carries three dropdowns in every cell (TT-1).
 */
class TimetableKitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    private function period(int $n = 1): ClassPeriod
    {
        return ClassPeriod::create([
            'name' => "P$n", 'start_time' => sprintf('%02d:00', 7 + $n), 'end_time' => sprintf('%02d:45', 7 + $n),
            'position' => $n, 'is_active' => true,
        ]);
    }

    private function lifecycle(string $prefix, string $var, callable $make): void
    {
        $a = $make(1);
        $b = $make(2);

        $this->delete(route("$prefix.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$prefix.index"))->assertOk()
            ->assertViewHas($var, fn ($p) => ! in_array($a->id, $this->ids($p)) && in_array($b->id, $this->ids($p)));
        $this->get(route("$prefix.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => in_array($a->id, $this->ids($p)) && ! in_array($b->id, $this->ids($p)));

        $this->post(route("$prefix.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('error');
        $this->delete(route("$prefix.destroy", $a));
        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('status');
        $this->assertNull($a::withTrashed()->find($a->id));

        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]]);
        $this->post(route("$prefix.bulk"), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull($b::withTrashed()->find($b->id));
        $this->post(route("$prefix.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');

        $c = $make(3);
        $teacher = User::where('username', 'teacher-tester')->first() ?? $this->actingAsRole('teacher');
        $this->actingAs($teacher);
        $this->delete(route("$prefix.destroy", $c))->assertForbidden();
        $this->post(route("$prefix.restore", $c->id))->assertForbidden();
        $this->delete(route("$prefix.force", $c->id))->assertForbidden();
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
        $this->actingAs($this->admin);
    }

    public function test_periods_and_classrooms_follow_the_trash_lifecycle(): void
    {
        $this->lifecycle('timetable.periods', 'periods', fn ($n) => $this->period($n));
        $this->lifecycle('timetable.classrooms', 'classrooms', fn ($n) => Classroom::create(['room_no' => "Room $n", 'capacity' => 30, 'is_active' => true]));
    }

    public function test_lists_are_paginated_numbered_and_searchable(): void
    {
        foreach (range(1, 25) as $i) {
            Classroom::create(['room_no' => sprintf('Hall %02d', $i), 'capacity' => 20, 'is_active' => true]);
        }

        $this->get(route('timetable.classrooms.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Hall 11')->assertDontSee('Hall 01')->assertSee('Showing 11–20 of 25');
        $this->get(route('timetable.classrooms.index', ['q' => 'Hall 07']))->assertOk()->assertSee('Hall 07')->assertDontSee('Hall 08');
    }

    public function test_every_index_create_show_and_edit_page_renders(): void
    {
        $period = $this->period();
        $room = Classroom::create(['room_no' => 'R1', 'capacity' => 30, 'is_active' => true]);
        $q = $this->placement;

        foreach ([
            route('timetable.periods.index'), route('timetable.periods.create'), route('timetable.periods.show', $period), route('timetable.periods.edit', $period),
            route('timetable.periods.index', ['trashed' => 1]),
            route('timetable.classrooms.index'), route('timetable.classrooms.create'), route('timetable.classrooms.show', $room), route('timetable.classrooms.edit', $room),
            route('timetable.classrooms.index', ['trashed' => 1]),
            route('timetable.builder'), route('timetable.builder', $q),
            route('timetable.routine'), route('timetable.routine', $q),
            route('timetable.teacher'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    // ---- TT-1: builder -------------------------------------------------------

    public function test_the_builder_keeps_a_small_page_and_a_cleared_slot_can_be_filled_again(): void
    {
        foreach (range(1, 6) as $n) {
            $this->period($n);
        }
        foreach (['A', 'B', 'C'] as $n) {
            Subject::create(['name' => "Sub $n", 'type' => 'theory', 'is_active' => true]);
        }
        $period = ClassPeriod::first();
        $subject = Subject::first();
        $q = $this->placement;

        // Three pickers in one editor, not three in each of the ~36 cells.
        $html = $this->get(route('timetable.builder', $q))->assertOk()->getContent();
        $this->assertLessThan(12, substr_count($html, '<select'));

        $cell = fn (?int $subjectId) => ['entries' => [$period->id => ['saturday' => ['subject_id' => $subjectId, 'teacher_id' => null, 'classroom_id' => null]]]] + $q;

        $this->put(route('timetable.builder.update'), $cell($subject->id))->assertSessionHasNoErrors();
        $this->assertSame(1, TimetableEntry::count());

        $this->put(route('timetable.builder.update'), $cell(null))->assertSessionHasNoErrors();
        $this->assertSame(0, TimetableEntry::count());

        // The slot's unique index still held the cleared row: filling it again used to be a 500.
        $this->put(route('timetable.builder.update'), $cell($subject->id))->assertSessionHasNoErrors();
        $this->assertSame(1, TimetableEntry::count());
        $this->assertSame(1, TimetableEntry::withTrashed()->count());

        // A day or period that does not exist is refused instead of saved.
        $this->put(route('timetable.builder.update'), ['entries' => [$period->id => ['someday' => ['subject_id' => $subject->id]]]] + $q)
            ->assertSessionHasErrors('entries');
        $this->put(route('timetable.builder.update'), ['entries' => [999999 => ['saturday' => ['subject_id' => $subject->id]]]] + $q)
            ->assertSessionHasErrors('entries');
    }

    // ---- VAL-1 and restore guards ------------------------------------------------

    public function test_oversized_numbers_are_field_errors_and_a_trashed_period_or_room_cannot_come_back_as_a_twin(): void
    {
        $this->post(route('timetable.periods.store'), ['name' => 'Big', 'start_time' => '09:00', 'end_time' => '09:45', 'position' => 99999999999, 'is_active' => 1])
            ->assertSessionHasErrors('position');
        $this->post(route('timetable.classrooms.store'), ['room_no' => 'Big', 'capacity' => 99999999999])->assertSessionHasErrors('capacity');

        // A trashed period whose time has since been taken stays in the trash.
        $old = $this->period(1);
        $old->delete();
        ClassPeriod::create(['name' => 'Replacement', 'start_time' => '08:00', 'end_time' => '08:45', 'position' => 1, 'is_active' => true]);
        $this->post(route('timetable.periods.restore', $old->id))->assertSessionHas('error');
        $this->assertSoftDeleted($old);

        $room = Classroom::create(['room_no' => 'R-9', 'is_active' => true]);
        $room->delete();
        Classroom::create(['room_no' => 'R-9', 'is_active' => true]);
        $this->post(route('timetable.classrooms.restore', $room->id))->assertSessionHas('error');
        $this->assertSoftDeleted($room);
    }
}
