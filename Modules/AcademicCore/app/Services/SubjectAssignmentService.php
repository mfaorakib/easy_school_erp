<?php

namespace Modules\AcademicCore\Services;

use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\ClassSection;
use Modules\AcademicCore\Models\SubjectAssignment;

/**
 * Assign subjects (+teacher, +optional stream) to a class/section (the
 * reference system assignSubjectStore).
 *  - section given + replace: update the ticked subjects, trash the unticked ones
 *  - no section: broadcast one row per section of the class (append)
 *
 * A pair's student_group_id restricts that subject to one stream (Science/
 * Commerce/Arts) within the class+section — e.g. Physics only for the
 * Science group — leaving it null keeps the subject visible to every
 * student in the class+section, same as before this existed.
 *
 * @param  array<int,array{subject_id:int, teacher_id:int|null, student_group_id:int|null}>  $pairs
 */
class SubjectAssignmentService
{
    public function assign(int $classId, ?int $sectionId, array $pairs, bool $replace = true): void
    {
        DB::transaction(function () use ($classId, $sectionId, $pairs, $replace) {
            if ($sectionId === null) {
                // Broadcast to every section of the class (append, per original).
                $sectionIds = ClassSection::where('class_id', $classId)->pluck('section_id');
                foreach ($sectionIds as $sid) {
                    $this->insertPairs($classId, $sid, $pairs);
                }

                return;
            }

            if ($replace) {
                // Subjects dropped from the ticked list go to the Trash (restorable); the ones
                // still ticked keep their row and only get a new teacher/stream.
                $keep = array_map(fn ($p) => (int) $p['subject_id'], $pairs);

                SubjectAssignment::where('class_id', $classId)
                    ->where('section_id', $sectionId)
                    ->whereNotIn('subject_id', $keep)
                    ->get()
                    ->each->delete();
            }

            $this->insertPairs($classId, $sectionId, $pairs);
        });
    }

    private function insertPairs(int $classId, int $sectionId, array $pairs): void
    {
        foreach ($pairs as $pair) {
            $attrs = [
                'teacher_id' => $pair['teacher_id'] ?? null,
                'student_group_id' => $pair['student_group_id'] ?? null,
            ];

            $existing = SubjectAssignment::where('class_id', $classId)
                ->where('section_id', $sectionId)
                ->where('subject_id', $pair['subject_id'])
                ->first();

            $existing
                ? $existing->update($attrs)
                : SubjectAssignment::create($attrs + [
                    'class_id' => $classId,
                    'section_id' => $sectionId,
                    'subject_id' => $pair['subject_id'],
                ]);
        }
    }
}
