<?php

namespace Modules\Timetable\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Timetable\Models\Classroom;
use Tests\TestCase;

/**
 * Classroom form.
 *
 * Found by typing into the real form: two rooms could share a room number
 * (indistinguishable on the timetable), and a capacity of 99999999999 would
 * not fit the unsigned-int column.
 */
class ClassroomValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_valid_classroom_saves(): void
    {
        $this->post('/timetable/classrooms', ['room_no' => 'R-101', 'capacity' => 40])->assertSessionHasNoErrors();

        $this->assertSame(1, Classroom::count());
    }

    public function test_a_second_room_with_the_same_number_is_rejected(): void
    {
        Classroom::create(['room_no' => 'R-101', 'is_active' => true]);

        $this->post('/timetable/classrooms', ['room_no' => 'R-101'])->assertSessionHasErrors('room_no');

        $this->assertSame(1, Classroom::count());
    }

    public function test_editing_a_room_without_renumbering_it_still_saves(): void
    {
        $room = Classroom::create(['room_no' => 'R-101', 'capacity' => 30, 'is_active' => true]);

        $this->put("/timetable/classrooms/{$room->id}", ['room_no' => 'R-101', 'capacity' => 45])
            ->assertSessionHasNoErrors();

        $this->assertSame(45, $room->fresh()->capacity);
    }

    public function test_renumbering_a_room_onto_another_roomss_number_is_rejected(): void
    {
        Classroom::create(['room_no' => 'R-101', 'is_active' => true]);
        $other = Classroom::create(['room_no' => 'R-102', 'is_active' => true]);

        $this->put("/timetable/classrooms/{$other->id}", ['room_no' => 'R-101'])->assertSessionHasErrors('room_no');

        $this->assertSame('R-102', $other->fresh()->room_no);
    }

    public function test_a_deleted_rooms_number_can_be_used_again(): void
    {
        Classroom::create(['room_no' => 'R-101', 'is_active' => true])->delete();

        $this->post('/timetable/classrooms', ['room_no' => 'R-101'])->assertSessionHasNoErrors();
    }

    public function test_a_capacity_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/timetable/classrooms', ['room_no' => 'R-9', 'capacity' => 99999999999])
            ->assertSessionHasErrors('capacity');

        $this->assertSame(0, Classroom::count());
    }
}
