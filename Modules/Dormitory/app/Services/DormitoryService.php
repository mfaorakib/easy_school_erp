<?php

namespace Modules\Dormitory\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\Student;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\StudentDormitory;
use RuntimeException;

/**
 * Dormitory room allocation. One allocation per student per academic year;
 * a room cannot be filled beyond its bed capacity, and a boys' / girls' dormitory
 * only takes students of that gender.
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

            $this->assertGenderFits($studentId, $room);

            $alreadyHere = StudentDormitory::where('student_id', $studentId)
                ->where('academic_year_id', $yearId)
                ->where('dormitory_room_id', $roomId)->exists();

            if (! $alreadyHere && $room->free_beds < 1) {
                throw new RuntimeException(__('a8.room_full', ['room' => $room->room_no, 'capacity' => $room->capacity]));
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

    /**
     * A boy in a girls' hostel (QA M-5). Only a recorded, clearly male/female gender
     * can clash: a student with no gender on file, or "other", is not blocked, and a
     * mixed dormitory takes everyone.
     */
    private function assertGenderFits(int $studentId, DormitoryRoom $room): void
    {
        $wanted = ['boys' => 'male', 'girls' => 'female'][$room->dormitory?->type] ?? null;
        if ($wanted === null) {
            return;
        }

        $student = Student::with('gender')->find($studentId);
        $actual = $this->normaliseGender($student?->gender?->name);

        if ($actual !== null && $actual !== $wanted) {
            throw new RuntimeException(__('a8.gender_mismatch', [
                'student' => $student->full_name,
                'dormitory' => $room->dormitory->name,
                'type' => __('a8.type_'.$room->dormitory->type),
            ]));
        }
    }

    private function normaliseGender(?string $name): ?string
    {
        $name = Str::lower(trim((string) $name));

        return match (true) {
            in_array($name, ['male', 'boy', 'm', 'man', 'ছেলে', 'পুরুষ', 'ذكر'], true) => 'male',
            in_array($name, ['female', 'girl', 'f', 'woman', 'মেয়ে', 'নারী', 'মহিলা', 'أنثى'], true) => 'female',
            default => null,
        };
    }

    public function unassignStudent(int $studentId): void
    {
        StudentDormitory::where('student_id', $studentId)
            ->where('academic_year_id', Context::academicYearId())
            ->delete();
    }
}
