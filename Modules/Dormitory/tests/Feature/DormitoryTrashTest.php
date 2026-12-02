<?php

namespace Modules\Dormitory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\RoomType;
use Modules\Dormitory\Models\StudentDormitory;
use Modules\Dormitory\Tests\Concerns\AssertsTrashContract;
use Modules\Foundation\Models\BaseGroup;
use Tests\TestCase;

/** Soft delete + Active|Trash tabs + restore + force delete + bulk, for every Dormitory list; plus QA M-5 and M-11. */
class DormitoryTrashTest extends TestCase
{
    use AssertsTrashContract, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function hall(string $name, string $type = 'mixed'): Dormitory
    {
        return Dormitory::create(['name' => $name, 'type' => $type, 'is_active' => true]);
    }

    private function room(string $no, ?Dormitory $hall = null, int $capacity = 2): DormitoryRoom
    {
        return DormitoryRoom::create([
            'dormitory_id' => ($hall ?? $this->hall('Hall '.$no.uniqid()))->id,
            'room_no' => $no, 'capacity' => $capacity, 'is_active' => true,
        ]);
    }

    /** @param  string|null  $gender  "Male" | "Female" | null */
    private function student(string $name, ?string $gender = null): Student
    {
        $data = ['first_name' => $name] + $this->classAndSection();
        if ($gender) {
            $group = BaseGroup::firstOrCreate(['slug' => 'gender'], ['name' => 'Gender', 'is_system' => true]);
            $data['gender_id'] = $group->setups()->firstOrCreate(['name' => $gender], ['is_active' => true])->id;
        }

        return app(StudentAdmissionService::class)->admit($data);
    }

    private function allocation(string $name, ?DormitoryRoom $room = null): StudentDormitory
    {
        return StudentDormitory::create([
            'student_id' => $this->student($name)->id,
            'dormitory_room_id' => ($room ?? $this->room('R'.uniqid(), null, 5))->id,
        ]);
    }

    public function test_dormitories_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->hall($n), 'dormitory.dormitories', 'dormitories');
    }

    public function test_room_types_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => RoomType::create(['name' => $n, 'is_active' => true]), 'dormitory.room-types', 'roomTypes');
    }

    public function test_rooms_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->room($n), 'dormitory.rooms', 'rooms');
    }

    public function test_room_allocations_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->allocation($n), 'dormitory.students', 'allocations');
    }

    public function test_the_lists_are_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->hall($n), 'dormitory.dormitories', 'dormitories');
    }

    public function test_the_room_list_is_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->room($n), 'dormitory.rooms', 'rooms');
    }

    public function test_deleting_without_permission_is_forbidden(): void
    {
        $this->assertDeleteNeedsPermission(fn ($n) => $this->hall($n), 'dormitory.dormitories');
    }

    public function test_a_dormitory_with_rooms_cannot_be_deleted_forever(): void
    {
        $hall = $this->hall('Noor');
        $this->room('1', $hall);
        $hall->delete();

        $this->delete(route('dormitory.dormitories.force', $hall->id))->assertSessionHas('error');
        $this->assertNotNull(Dormitory::withTrashed()->find($hall->id));
    }

    public function test_a_room_with_allocations_cannot_be_deleted_forever(): void
    {
        $row = $this->allocation('Kept');
        $room = $row->room;
        $room->delete();

        $this->delete(route('dormitory.rooms.force', $room->id))->assertSessionHas('error');
        $this->assertNotNull(DormitoryRoom::withTrashed()->find($room->id));
    }

    public function test_restoring_a_student_into_a_full_room_is_refused(): void
    {
        $room = $this->room('9', null, 1);
        $first = $this->allocation('First', $room);
        $first->delete();
        $this->allocation('Second', $room);

        $this->post(route('dormitory.students.restore', $first->id))->assertSessionHas('error');
        $this->assertSoftDeleted($first);
        $this->post(route('dormitory.students.bulk'), ['action' => 'restore', 'ids' => [$first->id]])->assertSessionHas('error');
        $this->assertSoftDeleted($first);
    }

    // ---- QA M-5: a boy in a girls' hostel

    public function test_a_boy_cannot_be_allocated_to_a_girls_dormitory_and_a_girl_can(): void
    {
        $room = $this->room('G1', $this->hall('Girls Hall', 'girls'));
        $boy = $this->student('Mehedi', 'Male');
        $girl = $this->student('Mim', 'Female');

        $this->post('/dormitory/students', ['student_id' => $boy->id, 'dormitory_room_id' => $room->id])
            ->assertSessionHasErrors('dormitory_room_id');
        $this->assertSame(0, StudentDormitory::count());

        $this->post('/dormitory/students', ['student_id' => $girl->id, 'dormitory_room_id' => $room->id])->assertSessionHasNoErrors();
        $this->assertSame(1, StudentDormitory::count());
    }

    public function test_a_girl_cannot_be_allocated_to_a_boys_dormitory(): void
    {
        $room = $this->room('B1', $this->hall('Boys Hall', 'boys'));
        $girl = $this->student('Mim', 'Female');

        $this->post('/dormitory/students', ['student_id' => $girl->id, 'dormitory_room_id' => $room->id])
            ->assertSessionHasErrors('dormitory_room_id');
    }

    public function test_a_mixed_dormitory_and_an_unrecorded_gender_are_not_blocked(): void
    {
        $mixed = $this->room('M1', $this->hall('Mixed Hall', 'mixed'));
        $girls = $this->room('G2', $this->hall('Girls Hall 2', 'girls'));

        $this->post('/dormitory/students', ['student_id' => $this->student('Rafi', 'Male')->id, 'dormitory_room_id' => $mixed->id])->assertSessionHasNoErrors();
        // No gender on file: nothing to compare, so it is not refused.
        $this->post('/dormitory/students', ['student_id' => $this->student('Unknown')->id, 'dormitory_room_id' => $girls->id])->assertSessionHasNoErrors();
    }

    public function test_the_gender_rule_applies_when_moving_a_student_to_another_room(): void
    {
        $boys = $this->room('B2', $this->hall('Boys Hall 2', 'boys'));
        $girls = $this->room('G3', $this->hall('Girls Hall 3', 'girls'));
        $boy = $this->student('Sabbir', 'Male');
        $this->post('/dormitory/students', ['student_id' => $boy->id, 'dormitory_room_id' => $boys->id])->assertSessionHasNoErrors();
        $row = StudentDormitory::firstOrFail();

        $this->put(route('dormitory.students.update', $row), ['dormitory_room_id' => $girls->id])->assertSessionHasErrors('dormitory_room_id');
        $this->assertSame($boys->id, $row->fresh()->dormitory_room_id);
    }

    // ---- QA M-11

    public function test_the_allocation_create_page_exists(): void
    {
        $this->room('1');
        $this->student('Anyone');

        $this->get('/dormitory/students/create')->assertOk();
    }

    public function test_the_active_flag_can_be_switched_off(): void
    {
        $this->post('/dormitory/dormitories', ['name' => 'Off', 'type' => 'boys', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(Dormitory::firstOrFail()->is_active);
    }
}
