<?php

namespace Modules\Examination\Services;

use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Student;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;

/**
 * The exam routine (seat/sitting timetable) for a class-section.
 *
 * Both the printable routine and the guardian portal read through here so a
 * parent's phone and the notice-board copy can never disagree about when a
 * paper starts. Ordering is by date then start time, with undated rows last --
 * a half-built schedule is common while a school is still fixing dates, and
 * burying the unset rows at the bottom keeps the fixed ones readable.
 */
class ExamRoutineService
{
    /**
     * Rows for one exam and class-section, ordered as they should be read.
     *
     * @return Collection<int,ExamSchedule>
     */
    public function forClass(int $examId, int $classId, int $sectionId): Collection
    {
        return ExamSchedule::with('subject')
            ->where('exam_id', $examId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->get()
            ->sortBy([
                fn ($a, $b) => $this->compareNullable($a->exam_date, $b->exam_date),
                fn ($a, $b) => $this->compareNullable($a->start_time, $b->start_time),
            ])
            ->values();
    }

    /**
     * One student's routine: their own class-section's rows for an exam.
     *
     * Returns an empty collection when the student has no live enrolment --
     * a left student has no class to build a routine from.
     */
    public function forStudent(Student $student, int $examId): Collection
    {
        $record = $student->liveRecord()->first();

        if (! $record) {
            return collect();
        }

        return $this->forClass($examId, (int) $record->class_id, (int) $record->section_id);
    }

    /**
     * Exams that actually have a routine for this student's class-section.
     *
     * An exam with no scheduled papers would open an empty page, so it is not
     * offered in the first place.
     */
    public function examsForStudent(Student $student): Collection
    {
        $record = $student->liveRecord()->first();

        if (! $record) {
            return collect();
        }

        $examIds = ExamSchedule::where('class_id', $record->class_id)
            ->where('section_id', $record->section_id)
            ->distinct()
            ->pluck('exam_id');

        return Exam::with('type')
            ->whereIn('id', $examIds)
            ->orderByDesc('id')
            ->get();
    }

    /** Nulls sort last, so a date that is still unset does not head the list. */
    private function compareNullable($a, $b): int
    {
        if ($a === null && $b === null) {
            return 0;
        }

        if ($a === null) {
            return 1;
        }

        if ($b === null) {
            return -1;
        }

        return (string) $a <=> (string) $b;
    }
}
