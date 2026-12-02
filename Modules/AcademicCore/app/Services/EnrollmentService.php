<?php

namespace Modules\AcademicCore\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Foundation\Services\SettingService;

/**
 * Central enrollment routine (the reference system insertStudentRecord). Reused by admission
 * and promotion. Creates/updates ONE student_records row and enforces:
 *  - single default enrollment per student per year
 *  - single-roll-per-year vs per-record roll (multiple_roll setting)
 *  - roll auto-assignment (max in the target slot + 1) when none supplied
 *
 * All cross-year reads bypass the active-year global scope (allYears()).
 */
class EnrollmentService
{
    /** Highest roll number a section may hand out or accept. */
    public const MAX_ROLL = 500;

    public function __construct(private readonly SettingService $settings) {}

    public function enroll(
        int $studentId,
        int $classId,
        int $sectionId,
        ?int $yearId = null,
        ?int $rollNo = null,
        bool $isDefault = true,
        bool $isPromote = false,
        ?int $recordId = null,
    ): StudentRecord {
        $yearId ??= Context::academicYearId();

        return DB::transaction(function () use ($studentId, $classId, $sectionId, $yearId, $rollNo, $isDefault, $isPromote, $recordId) {
            // Roll number: keep supplied, else auto = max in the target slot + 1.
            $autoAssigned = $rollNo === null;

            $slot = fn () => StudentRecord::allYears()
                ->where('academic_year_id', $yearId)
                ->where('class_id', $classId)
                ->where('section_id', $sectionId);

            $rollNo ??= (int) $slot()->max('roll_no') + 1;

            // B-3: an unbounded "highest + 1" ran a section's rolls up to 788. Past the cap,
            // fall back to the lowest number nobody holds, and refuse only when the section is truly full.
            if ($autoAssigned && $rollNo > self::MAX_ROLL) {
                $used = $slot()->when($recordId, fn ($q) => $q->whereKeyNot($recordId))->pluck('roll_no')->filter()->flip();
                $rollNo = collect(range(1, self::MAX_ROLL))->first(fn ($n) => ! $used->has($n)) ?? $rollNo;
            }

            if ($rollNo < 1 || $rollNo > self::MAX_ROLL) {
                throw ValidationException::withMessages([
                    'roll_no' => __('a1.roll_out_of_range', ['max' => self::MAX_ROLL]),
                ]);
            }

            // A hand-entered roll that another student in the same slot already
            // holds used to be accepted, leaving two "Roll 11"s in one section.
            // Auto-assigned numbers are collision-free by construction, so only
            // a supplied one needs checking.
            if (! $autoAssigned) {
                $taken = StudentRecord::allYears()
                    ->where('academic_year_id', $yearId)
                    ->where('class_id', $classId)
                    ->where('section_id', $sectionId)
                    ->where('roll_no', $rollNo)
                    ->where('student_id', '!=', $studentId)
                    ->when($recordId, fn ($q) => $q->whereKeyNot($recordId))
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        'roll_no' => "Roll number {$rollNo} is already used by another student in this class and section.",
                    ]);
                }
            }

            // Single default per student per year.
            if ($isDefault) {
                StudentRecord::allYears()
                    ->where('student_id', $studentId)
                    ->where('academic_year_id', $yearId)
                    ->when($recordId, fn ($q) => $q->whereKeyNot($recordId))
                    ->update(['is_default' => false]);
            }

            // Single LIVE enrollment (is_promote = 0) per student per year. When
            // this row is the live one, demote any other live record for the same
            // (student, year) to historical first — e.g. a student pre-admitted a
            // year ahead who is now promoted into a different class in that year.
            // Scoped to $yearId, so records in OTHER years (promotion history) are
            // untouched; excludes the record being updated so re-enrolling is a
            // no-op.
            if (! $isPromote) {
                StudentRecord::allYears()
                    ->where('student_id', $studentId)
                    ->where('academic_year_id', $yearId)
                    ->where('is_promote', false)
                    ->when($recordId, fn ($q) => $q->whereKeyNot($recordId))
                    ->update(['is_promote' => true]);
            }

            $attributes = [
                'student_id' => $studentId,
                'class_id' => $classId,
                'section_id' => $sectionId,
                'academic_year_id' => $yearId,
                'roll_no' => $rollNo,
                'is_default' => $isDefault,
                'is_promote' => $isPromote,
            ];

            $record = $recordId
                ? tap(StudentRecord::allYears()->findOrFail($recordId))->update($attributes)
                : StudentRecord::create($attributes);

            // Single-roll mode: one roll number across all of the student's
            // records in this year.
            if (! $this->settings->get('multiple_roll', false)) {
                StudentRecord::allYears()
                    ->where('student_id', $studentId)
                    ->where('academic_year_id', $yearId)
                    ->update(['roll_no' => $rollNo]);
            }

            return $record;
        });
    }
}
