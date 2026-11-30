<?php

namespace Modules\Dormitory\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\StudentDormitory;
use RuntimeException;

/**
 * Dormitory room allocation. One allocation per student per academic year;
 * a room cannot be filled beyond its bed capacity.
 */
class DormitoryService
{
    public function assignStudent(int $studentId, int $roomId): StudentDormitory
    {
        $yearId = Context::academicYearId();

        // The capacity check and the allocation must be atomic on a locked room
        // row: read outside a transaction, two students could be assigned the
        // same last bed at the same moment and the room would be over-filled.
        return DB::transaction(function () use ($studentId, $roomId, $yearId) {
            $room = DormitoryRoom::lockForUpdate()->findOrFail($roomId);

            $alreadyHere = StudentDormitory::where('student_id', $studentId)
                ->where('academic_year_id', $yearId)
                ->where('dormitory_room_id', $roomId)->exists();

            if (! $alreadyHere && $room->free_beds < 1) {
                throw new RuntimeException("Room {$room->room_no} is full (capacity {$room->capacity}).");
            }

            // withTrashed(): see TransportService::assignStudent() — a
            // soft-deleted allocation still owns the (student, year) unique
            // key, so re-allocating a student who had been removed failed.
            $allocation = StudentDormitory::withTrashed()->firstOrNew(['student_id' => $studentId, 'academic_year_id' => $yearId]);
            $allocation->fill(['dormitory_room_id' => $roomId]);

            if ($allocation->trashed()) {
                $allocation->restore();
            }

            $allocation->save();

            return $allocation;
        });
    }

    public function unassignStudent(int $studentId): void
    {
        StudentDormitory::where('student_id', $studentId)
            ->where('academic_year_id', Context::academicYearId())
            ->delete();
    }
}
