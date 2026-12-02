<?php

namespace Modules\Dormitory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\RoomType;
use Modules\Dormitory\Models\StudentDormitory;
use Tests\TestCase;

/** Every index / create / show / edit page renders for a super-admin (Blade errors are otherwise invisible). */
class DormitorySmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_dormitory_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $hall = Dormitory::create(['name' => 'North Hall', 'type' => 'boys', 'address' => 'Campus', 'is_active' => true]);
        $type = RoomType::create(['name' => 'AC Double', 'is_active' => true]);
        $room = DormitoryRoom::create(['dormitory_id' => $hall->id, 'room_type_id' => $type->id, 'room_no' => '101', 'capacity' => 2, 'cost' => 1500, 'is_active' => true]);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Boarder'] + $this->classAndSection());
        $row = StudentDormitory::create(['student_id' => $student->id, 'dormitory_room_id' => $room->id]);

        $pages = [
            route('dormitory.dormitories.index'), route('dormitory.dormitories.index', ['trashed' => 1]), route('dormitory.dormitories.create'),
            route('dormitory.dormitories.show', $hall), route('dormitory.dormitories.edit', $hall),
            route('dormitory.room-types.index'), route('dormitory.room-types.index', ['trashed' => 1]), route('dormitory.room-types.create'),
            route('dormitory.room-types.show', $type), route('dormitory.room-types.edit', $type),
            route('dormitory.rooms.index'), route('dormitory.rooms.index', ['trashed' => 1]), route('dormitory.rooms.create'),
            route('dormitory.rooms.show', $room), route('dormitory.rooms.edit', $room),
            route('dormitory.students.index'), route('dormitory.students.index', ['trashed' => 1]), route('dormitory.students.create'),
            route('dormitory.students.show', $row), route('dormitory.students.edit', $row),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('dormitory.dormitories.show', $hall))->assertSee('101');
        $this->get(route('dormitory.rooms.show', $room))->assertSee('Boarder');
    }
}
