<?php

namespace Modules\AcademicCore\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;

/**
 * Student promotion (the reference system SmStudentPromoteController::promote).
 *
 * Net effect: promotion NEVER edits the old enrollment's class. It LAYERS a new
 * student_records row for the target year, flips the old record is_promote = 1,
 * and writes an auditable student_promotions snapshot. Class/session history is
 * therefore fully reconstructable.
 *
 * @param array<int,array{student_id:int,class_id:int,section_id:?int,roll_no:?int,result:?string}> $items
 * @return array{promoted:int,graduated:int,skipped:int}
 */
class PromotionService
{
    public function __construct(private readonly EnrollmentService $enrollment) {}

    public function promote(int $fromYearId, int $toYearId, array $items, bool $graduateAll = false): array
    {
        $result = ['promoted' => 0, 'graduated' => 0, 'skipped' => 0];

        $studentIds = collect($items)->pluck('student_id')->filter()->map(fn ($id) => (int) $id)->unique();

        // Bulk-loaded once for the whole batch instead of once per student
        // inside promoteOne() — a promotion run touches every student in a
        // class/section (tens to low thousands at year-end), and each of
        // these was previously its own query per student.
        $students = Student::whereIn('id', $studentIds)->get()->keyBy('id');
        $preRecords = StudentRecord::allYears()
            ->whereIn('student_id', $studentIds)
            ->where('academic_year_id', $fromYearId)
            ->where('is_promote', false)
            ->get()->keyBy('student_id');

        // The "already promoted into this exact target slot" and "roll
        // already taken" checks both only ever look at the TARGET year, so
        // one bulk read of that year's records (grouped below by the two
        // shapes each check needs) replaces two queries per student.
        $targetYearRecords = StudentRecord::allYears()
            ->where('academic_year_id', $toYearId)
            ->where('is_promote', false)
            ->get();
        $targetByStudentClassSection = $targetYearRecords
            ->groupBy(fn ($r) => $r->student_id.':'.$r->class_id.':'.$r->section_id);
        $targetRollTaken = $targetYearRecords
            ->groupBy(fn ($r) => $r->class_id.':'.$r->section_id.':'.$r->roll_no);

        // Mutated as students are promoted within the loop below, so a later
        // item in the SAME batch still sees an earlier item's effect (two
        // students in one promotion run landing on the same target roll, or
        // the same student appearing twice, are caught exactly as they were
        // when each check re-queried the database per student).
        $seenSlots = $targetByStudentClassSection->keys()->flip();
        $seenRolls = $targetRollTaken->keys()->flip();

        DB::transaction(function () use ($fromYearId, $toYearId, $items, $graduateAll, $students, $preRecords, &$seenSlots, &$seenRolls, &$result) {
            foreach ($items as $item) {
                if (empty($item['student_id'])) {
                    continue;
                }

                $isGraduation = $graduateAll || empty($item['section_id']);

                if ($isGraduation) {
                    $this->graduate((int) $item['student_id'], $fromYearId, $students->get((int) $item['student_id']))
                        ? $result['graduated']++
                        : $result['skipped']++;
                    continue;
                }

                $outcome = $this->promoteOne(
                    (int) $item['student_id'],
                    (int) $item['class_id'],
                    (int) $item['section_id'],
                    $fromYearId,
                    $toYearId,
                    $item['roll_no'] ?? null,
                    $item['result'] ?? 'P',
                    $students->get((int) $item['student_id']),
                    $preRecords->get((int) $item['student_id']),
                    $seenSlots,
                    $seenRolls,
                );

                $outcome ? $result['promoted']++ : $result['skipped']++;
            }
        });

        return $result;
    }

    private function promoteOne(
        int $studentId,
        int $classId,
        int $sectionId,
        int $fromYearId,
        int $toYearId,
        ?int $rollNo,
        string $result,
        ?Student $student,
        ?StudentRecord $preRecord,
        \Illuminate\Support\Collection &$seenSlots,
        \Illuminate\Support\Collection &$seenRolls,
    ): bool {
        $slotKey = "{$studentId}:{$classId}:{$sectionId}";
        $rollKey = "{$classId}:{$sectionId}:{$rollNo}";

        // 1. Duplicate check — already promoted into the target slot?
        if ($seenSlots->has($slotKey)) {
            return false;
        }

        // 2. Roll clash when a roll was explicitly supplied.
        if ($rollNo !== null && $seenRolls->has($rollKey)) {
            throw ValidationException::withMessages([
                'roll_no' => "Roll no {$rollNo} already exists in the target class/section.",
            ]);
        }

        // 3 & 4. Audit snapshot, from the preloaded student/prior-record.
        StudentPromotion::create([
            'student_id'          => $studentId,
            'previous_class_id'   => $preRecord?->class_id,
            'current_class_id'    => $classId,
            'previous_section_id' => $preRecord?->section_id,
            'current_section_id'  => $sectionId,
            'previous_year_id'    => $fromYearId,
            'current_year_id'     => $toYearId,
            'admission_no'        => $student?->admission_no,
            'previous_roll_no'    => $preRecord?->roll_no,
            'current_roll_no'     => $rollNo,
            'student_info'        => $student?->only(['id', 'full_name', 'admission_no']),
            'result_status'       => $result,
            'academic_year_id'    => $toYearId,
        ]);

        // 5. New enrolment for the target year (live).
        $newRecord = $this->enrollment->enroll(
            studentId: $studentId,
            classId:   $classId,
            sectionId: $sectionId,
            yearId:    $toYearId,
            rollNo:    $rollNo,
            isDefault: true,
            isPromote: false,
        );

        // Record this promotion's effect so a LATER item in the same batch
        // sees it — enroll() may have auto-assigned the roll (when $rollNo
        // was null), so the key uses what was actually assigned, not the
        // input.
        $seenSlots->put($slotKey, true);
        $seenRolls->put("{$classId}:{$sectionId}:{$newRecord->roll_no}", true);

        // 6. Old record becomes historical.
        $preRecord?->update(['is_promote' => true]);

        return true;
    }

    /** Graduation branch: flag the live record, no new enrolment. */
    private function graduate(int $studentId, int $fromYearId, ?Student $student = null): bool
    {
        $record = StudentRecord::allYears()
            ->where('student_id', $studentId)
            ->where('academic_year_id', $fromYearId)
            ->where('is_promote', false)
            ->first();

        if (! $record) {
            return false;
        }

        $record->update(['is_graduate' => true, 'is_promote' => true]);

        // Same audit trail a promotion gets — otherwise a school has no
        // record of who graduated or when, only a flag on student_records.
        StudentPromotion::create([
            'student_id'          => $studentId,
            'previous_class_id'   => $record->class_id,
            'current_class_id'    => null,
            'previous_section_id' => $record->section_id,
            'current_section_id'  => null,
            'previous_year_id'    => $fromYearId,
            'current_year_id'     => $fromYearId,
            'admission_no'        => $student?->admission_no,
            'previous_roll_no'    => $record->roll_no,
            'current_roll_no'     => null,
            'student_info'        => $student?->only(['id', 'full_name', 'admission_no']),
            'result_status'       => 'G',
            'academic_year_id'    => $fromYearId,
        ]);

        return true;
    }
}
