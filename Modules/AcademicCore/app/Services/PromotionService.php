<?php

namespace Modules\AcademicCore\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\ExamResult;

/**
 * Student promotion (the reference system SmStudentPromoteController::promote).
 *
 * Net effect: promotion NEVER edits the old enrollment's class. It LAYERS a new
 * student_records row for the target year, flips the old record is_promote = 1,
 * and writes an auditable student_promotions snapshot. Class/session history is
 * therefore fully reconstructable.
 *
 * @param  array<int,array{student_id:int,class_id:int,section_id:?int,roll_no:?int,result:?string}>  $items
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

    /**
     * Where each student stands for the session, from their most RECENT exam result.
     *
     * "Failed" used to mean "failed any exam in the year", so a student who failed the
     * first term and then passed the annual exam was still shown as Failed. A student's
     * standing is the outcome of the last exam they have a result for; students with no
     * result at all are "N" (not yet assessed) rather than being lumped in with passes.
     *
     * @param  int[]  $studentIds
     * @return array<int,array{status:string,exam:?string}> keyed by student id; status P | F | N
     */
    public function outcomes(array $studentIds): array
    {
        $latest = ExamResult::query()
            ->whereIn('student_id', $studentIds)
            ->with('exam')
            ->orderBy('exam_id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->last());

        $out = [];
        foreach ($studentIds as $id) {
            $row = $latest->get($id);
            $out[(int) $id] = [
                'status' => $row ? ($row->is_pass ? 'P' : 'F') : 'N',
                'exam' => $row?->exam?->name,
            ];
        }

        return $out;
    }

    /**
     * Reverse one promotion (or graduation): the student goes back to the class they were
     * promoted out of. Refused when it can no longer be done cleanly - the student has
     * since moved on again, or the new session already holds their attendance, fees or
     * marks, which would be left pointing at a class they are no longer in.
     */
    public function undo(StudentPromotion $promotion): void
    {
        DB::transaction(function () use ($promotion) {
            if ($promotion->result_status === 'G') {
                $record = StudentRecord::allYears()
                    ->where('student_id', $promotion->student_id)
                    ->where('academic_year_id', $promotion->previous_year_id)
                    ->where('is_graduate', true)
                    ->latest('id')
                    ->first();

                if (! $record) {
                    $this->cannotUndo(__('a1.undo_no_record'));
                }

                $record->update(['is_graduate' => false, 'is_promote' => false]);
                $promotion->delete();

                return;
            }

            $new = StudentRecord::allYears()
                ->where('student_id', $promotion->student_id)
                ->where('academic_year_id', $promotion->current_year_id)
                ->where('class_id', $promotion->current_class_id)
                ->where('section_id', $promotion->current_section_id)
                ->where('is_promote', false)
                ->latest('id')
                ->first();

            $old = StudentRecord::allYears()
                ->where('student_id', $promotion->student_id)
                ->where('academic_year_id', $promotion->previous_year_id)
                ->where('class_id', $promotion->previous_class_id)
                ->where('is_promote', true)
                ->latest('id')
                ->first();

            if (! $new || ! $old) {
                $this->cannotUndo(__('a1.undo_moved_on'));
            }

            if ($this->hasActivity((int) $promotion->student_id, (int) $promotion->current_year_id)) {
                $this->cannotUndo(__('a1.undo_has_activity'));
            }

            $new->delete();
            $old->update(['is_promote' => false]);
            $promotion->delete();
        });
    }

    private function cannotUndo(string $message): never
    {
        throw ValidationException::withMessages(['promotion' => $message]);
    }

    /** Anything recorded for the student in that session that would be orphaned by moving them back. */
    private function hasActivity(int $studentId, int $yearId): bool
    {
        foreach (['student_attendances', 'fee_assignments', 'student_fines', 'marks', 'exam_results'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'academic_year_id')) {
                continue;
            }

            $q = DB::table($table)->where('student_id', $studentId)->where('academic_year_id', $yearId);

            if (Schema::hasColumn($table, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }

            if ($q->exists()) {
                return true;
            }
        }

        return false;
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
        Collection &$seenSlots,
        Collection &$seenRolls,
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

        // 5. New enrolment for the target year (live).
        $newRecord = $this->enrollment->enroll(
            studentId: $studentId,
            classId: $classId,
            sectionId: $sectionId,
            yearId: $toYearId,
            rollNo: $rollNo,
            isDefault: true,
            isPromote: false,
        );

        // 3 & 4. Audit snapshot, from the preloaded student/prior-record. Written after the
        // enrolment so it can record the roll the student was actually given.
        StudentPromotion::create([
            'student_id' => $studentId,
            'previous_class_id' => $preRecord?->class_id,
            'current_class_id' => $classId,
            'previous_section_id' => $preRecord?->section_id,
            'current_section_id' => $sectionId,
            'previous_year_id' => $fromYearId,
            'current_year_id' => $toYearId,
            'admission_no' => $student?->admission_no,
            'previous_roll_no' => $preRecord?->roll_no,
            'current_roll_no' => $newRecord->roll_no,
            'student_info' => $student?->only(['id', 'full_name', 'admission_no']),
            'result_status' => $result,
            'academic_year_id' => $toYearId,
        ]);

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
            'student_id' => $studentId,
            'previous_class_id' => $record->class_id,
            'current_class_id' => null,
            'previous_section_id' => $record->section_id,
            'current_section_id' => null,
            'previous_year_id' => $fromYearId,
            'current_year_id' => $fromYearId,
            'admission_no' => $student?->admission_no,
            'previous_roll_no' => $record->roll_no,
            'current_roll_no' => null,
            'student_info' => $student?->only(['id', 'full_name', 'admission_no']),
            'result_status' => 'G',
            'academic_year_id' => $fromYearId,
        ]);

        return true;
    }
}
