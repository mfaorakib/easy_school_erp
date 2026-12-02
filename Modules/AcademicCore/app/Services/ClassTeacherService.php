<?php

namespace Modules\AcademicCore\Services;

use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use RuntimeException;

/**
 * Class-teacher slots (the reference system SmAssignClassTeacherController). One active slot
 * per class+section+year; one-to-many teachers under it.
 */
class ClassTeacherService
{
    /** @param int[] $teacherIds */
    public function assign(int $classId, int $sectionId, array $teacherIds): ClassTeacherAssignment
    {
        $slot = ClassTeacherAssignment::withTrashed()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->first();

        if ($slot && ! $slot->trashed() && $slot->is_active) {
            throw new RuntimeException('Class Teacher already assigned.');
        }

        return DB::transaction(function () use ($slot, $classId, $sectionId, $teacherIds) {
            // The (class, section, year) slot is unique in the database, trashed rows included,
            // so a slot that was removed earlier is brought back instead of inserted again.
            if ($slot) {
                $slot->restore();
                $slot->update(['is_active' => true]);
                $slot->members()->delete();
            } else {
                $slot = ClassTeacherAssignment::create([
                    'class_id' => $classId,
                    'section_id' => $sectionId,
                    'is_active' => true,
                ]);
            }

            $this->syncTeachers($slot, $teacherIds);

            return $slot;
        });
    }

    /** @param int[] $teacherIds */
    public function update(ClassTeacherAssignment $slot, int $classId, int $sectionId, array $teacherIds): ClassTeacherAssignment
    {
        // Another slot must not already own this class+section for the year.
        $clash = ClassTeacherAssignment::withTrashed()->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->whereKeyNot($slot->id)
            ->exists();

        if ($clash) {
            throw new RuntimeException('Class Teacher already assigned.');
        }

        return DB::transaction(function () use ($slot, $classId, $sectionId, $teacherIds) {
            $slot->update(['class_id' => $classId, 'section_id' => $sectionId]);

            // Delete members, re-create (supports multiple teachers).
            $slot->members()->delete();
            $this->syncTeachers($slot, $teacherIds);

            return $slot;
        });
    }

    public function delete(ClassTeacherAssignment $slot): void
    {
        // Soft delete: the teachers stay linked so a restore from the Trash is complete.
        $slot->delete();
    }

    /** @param int[] $teacherIds */
    private function syncTeachers(ClassTeacherAssignment $slot, array $teacherIds): void
    {
        foreach (array_unique($teacherIds) as $teacherId) {
            $slot->members()->create(['teacher_id' => $teacherId]);
        }
    }
}
