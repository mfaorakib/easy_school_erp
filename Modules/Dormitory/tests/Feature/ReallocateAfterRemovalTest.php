<?php

namespace Modules\Dormitory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\StudentDormitory;
use Tests\TestCase;

/**
 * Found in the browser: removing a student from a room and allocating them
 * again surfaced a raw "Duplicate entry" SQL error.
 */
class ReallocateAfterRemovalTest extends TestCase
{
    use RefreshDatabase;

    private DormitoryRoom $room;

    private int $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $hall = Dormitory::create(['name' => 'Hall', 'is_active' => true]);
        $this->room = DormitoryRoom::create(['dormitory_id' => $hall->id, 'room_no' => '101', 'capacity' => 1, 'is_active' => true]);
        $this->student = app(StudentAdmissionService::class)->admit(['first_name' => 'Boarder'] + $this->classAndSection())->id;
    }

    public function test_a_student_removed_from_a_room_can_be_allocated_again(): void
    {
        $payload = ['student_id' => $this->student, 'dormitory_room_id' => $this->room->id];

        $this->post('/dormitory/students', $payload)->assertSessionHasNoErrors();
        $this->post('/dormitory/students/unassign', ['student_id' => $this->student]);
        $this->assertSame(0, StudentDormitory::count());

        $this->post('/dormitory/students', $payload)->assertSessionHasNoErrors();

        $this->assertSame(1, StudentDormitory::count());
        $this->assertSame(1, StudentDormitory::withTrashed()->count());
    }
}
