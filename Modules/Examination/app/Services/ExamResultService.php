<?php

namespace Modules\Examination\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\GradeScale;
use Modules\Examination\Models\Mark;

/**
 * Marks entry + result computation.
 *
 * Grade: a subject percentage is looked up in grade_scales (mark_from..mark_upto)
 *        → grade name + GPA point.
 * Result per student (across all scheduled subjects of the exam for their class):
 *   - a subject FAILS if the student is absent or scored below its pass_mark
 *   - if ANY subject fails → overall FAIL: gpa = 0.00, grade = "F"
 *   - else gpa = average of subject GPA points; grade = grade of overall %
 *   - rank within class/section by total marks (passers first)
 */
class ExamResultService
{
    /** Live students of a class/section with their mark for one subject. */
    public function marksRoster(int $examId, int $classId, int $sectionId, int $subjectId): array
    {
        $students = StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')->orderBy('roll_no')->get();

        $marks = Mark::where('exam_id', $examId)->where('subject_id', $subjectId)
            ->whereIn('student_id', $students->pluck('student_id'))
            ->get()->keyBy('student_id');

        return $students->map(fn ($r) => [
            'student'   => $r->student,
            'roll_no'   => $r->roll_no,
            'marks'     => optional($marks->get($r->student_id))->marks_obtained,
            'practical' => optional($marks->get($r->student_id))->practical_marks,
            'absent'    => (bool) optional($marks->get($r->student_id))->is_absent,
        ])->filter(fn ($x) => $x['student'])->values()->all();
    }

    /** Save marks for one exam/class/section/subject. $rows = [student_id => ['marks'=>, 'practical'=>, 'absent'=>]]. */
    public function saveMarks(int $examId, int $classId, int $sectionId, int $subjectId, array $rows): int
    {
        $yearId = Context::academicYearId();

        // Marks are posted as student_id => mark, so a hand-crafted POST could
        // file a mark for a student who isn't in this class/section at all.
        // Keep only the students actually enrolled in the slot being marked
        // (same guard the attendance roster uses).
        $enrolled = StudentRecord::live()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->pluck('student_id')
            ->all();

        $rows = array_intersect_key($rows, array_flip($enrolled));

        return DB::transaction(function () use ($examId, $classId, $sectionId, $subjectId, $rows, $yearId) {
            $n = 0;
            foreach ($rows as $studentId => $row) {
                Mark::updateOrCreate(
                    ['exam_id' => $examId, 'student_id' => (int) $studentId, 'subject_id' => $subjectId],
                    [
                        'class_id'         => $classId,
                        'section_id'       => $sectionId,
                        'marks_obtained'   => $row['marks'] ?? 0,
                        // null, not 0: "this subject has no practical" and "sat
                        // it and scored nothing" must stay distinguishable, or
                        // every theory-only subject would look like a zero.
                        'practical_marks'  => ($row['practical'] ?? null) === null || $row['practical'] === ''
                            ? null
                            : (float) $row['practical'],
                        'is_absent'        => ! empty($row['absent']),
                        'academic_year_id' => $yearId,
                    ],
                );
                $n++;
            }

            return $n;
        });
    }

    /** Recompute and store results for every live student of a class/section. */
    public function computeResults(int $examId, int $classId, int $sectionId): int
    {
        $yearId    = Context::academicYearId();
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->get()->keyBy('subject_id');

        if ($schedules->isEmpty()) {
            return 0;
        }

        $students = StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->pluck('student_id')->unique();

        $marks = Mark::where('exam_id', $examId)
            ->whereIn('student_id', $students)
            ->get()->groupBy('student_id');

        // Loaded once for the whole batch rather than once per student per
        // subject — GradeScale is a small, rarely-changing lookup table, so
        // re-querying it inside resultFor()'s loop (previously ~1 query per
        // subject per student — 16,000+ wasted queries school-wide at exam
        // time) bought nothing but cost a lot.
        $gradeScales = GradeScale::orderByDesc('mark_from')->get();

        $computed = collect();
        foreach ($students as $studentId) {
            $computed->push($this->resultFor($studentId, $schedules, $marks->get($studentId) ?? collect(), $gradeScales));
        }

        // Rank by total marks desc (reference default merit-list ordering).
        $ranked = $computed->sortByDesc('total_marks')->values();

        return DB::transaction(function () use ($ranked, $examId, $classId, $sectionId, $yearId) {
            $position = 0;
            foreach ($ranked as $r) {
                $position++;
                ExamResult::updateOrCreate(
                    ['exam_id' => $examId, 'student_id' => $r['student_id']],
                    [
                        'class_id'        => $classId,
                        'section_id'      => $sectionId,
                        'total_marks'     => $r['total_marks'],
                        'total_full_mark' => $r['total_full_mark'],
                        'gpa'             => $r['gpa'],
                        'grade'           => $r['grade'],
                        'is_pass'         => $r['is_pass'],
                        'position'        => $position,
                        'academic_year_id'=> $yearId,
                    ],
                );
            }

            return $ranked->count();
        });
    }

    /** The grade row a percentage falls into, from an already-loaded set (no query). */
    private function gradeForPercentage(Collection $gradeScales, float $percentage): ?GradeScale
    {
        return $gradeScales->first(fn ($g) => $percentage >= (float) $g->mark_from && $percentage <= (float) $g->mark_upto);
    }

    /** Highest grade whose GPA point ≤ the given GPA, from an already-loaded set (no query). */
    private function gradeForGpa(Collection $gradeScales, float $gpa): ?GradeScale
    {
        return $gradeScales->sortByDesc('gpa')->first(fn ($g) => (float) $g->gpa <= $gpa + 0.0001);
    }

    /**
     * @param  Collection<int,ExamSchedule>  $schedules
     * @param  Collection<int,Mark>  $studentMarks
     * @param  Collection<int,GradeScale>  $gradeScales  preloaded once per batch — see computeResults()
     */
    private function resultFor(int $studentId, Collection $schedules, Collection $studentMarks, Collection $gradeScales): array
    {
        $marksBySubject = $studentMarks->keyBy('subject_id');
        $totalMarks = 0.0;
        $totalFull  = 0.0;
        $points     = [];
        $failed     = false;

        foreach ($schedules as $subjectId => $schedule) {
            $mark = $marksBySubject->get($subjectId);

            // A subject with a practical is marked out of theory + practical, and
            // the two are graded together -- Physics 75 + 25 is one subject worth
            // 100, not two subjects. combinedFullMark() keeps that in one place.
            $hasPractical     = $schedule->hasPractical();
            $full             = $schedule->combinedFullMark();
            $theoryPass       = (float) $schedule->pass_mark;
            $practicalPass    = (float) ($schedule->practical_pass_mark ?? 0);

            $theoryObtained    = $mark ? (float) $mark->marks_obtained : 0.0;
            $practicalObtained = $mark ? (float) ($mark->practical_marks ?? 0) : 0.0;
            $obtained          = $theoryObtained + ($hasPractical ? $practicalObtained : 0.0);
            $absent            = $mark ? (bool) $mark->is_absent : true; // no mark entered = not sat

            $totalMarks += $absent ? 0 : $obtained;
            $totalFull  += $full;

            // Both papers have to be passed on their own: scoring full marks in
            // theory does not carry a failed practical, which is how the boards
            // treat it.
            $failedPaper = $theoryObtained < $theoryPass
                || ($hasPractical && $practicalObtained < $practicalPass);

            if ($absent || $failedPaper) {
                $failed   = true;
                $points[] = 0.0;
            } else {
                $pct      = $full > 0 ? $obtained / $full * 100 : 0;
                $points[] = (float) ($this->gradeForPercentage($gradeScales, $pct)->gpa ?? 0);
            }
        }

        // Overall GPA = simple average of subject GPA points; overall grade comes
        // from the GPA band (reference behaviour), not the raw percentage.
        $gpa   = $failed ? 0.0 : round(array_sum($points) / max(count($points), 1), 2);
        $grade = $failed ? 'F' : ($this->gradeForGpa($gradeScales, $gpa)->name ?? null);

        return [
            'student_id'      => $studentId,
            'total_marks'     => round($totalMarks, 2),
            'total_full_mark' => round($totalFull, 2),
            'gpa'             => $gpa,
            'grade'           => $grade,
            'is_pass'         => ! $failed,
        ];
    }

    /**
     * One student's full progress report (report card) for an already-
     * computed exam: subject-wise marks/grade, the overall result row, and
     * class size — everything the print view needs, in one call.
     *
     * @return array{result: ExamResult, subjects: array<int,array{subject: \Modules\AcademicCore\Models\Subject, full_mark: float, pass_mark: float, obtained: ?float, absent: bool, grade: ?string, gpa: float}>, classSize: int}|null
     */
    public function progressReport(int $examId, int $studentId): ?array
    {
        $result = ExamResult::where('exam_id', $examId)->where('student_id', $studentId)->first();
        if (! $result) {
            return null;
        }

        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $result->class_id)->where('section_id', $result->section_id)
            ->with('subject')->orderBy('subject_id')->get();

        $marks = Mark::where('exam_id', $examId)->where('student_id', $studentId)
            ->get()->keyBy('subject_id');

        $gradeScales = GradeScale::orderByDesc('mark_from')->get();

        $subjects = $schedules->map(function ($schedule) use ($marks, $gradeScales) {
            $mark = $marks->get($schedule->subject_id);
            $absent = $mark ? (bool) $mark->is_absent : true;

            // Same combination rule as resultFor(), so the report card's subject
            // rows agree with the overall result printed beneath them.
            $hasPractical = $schedule->hasPractical();
            $full         = $schedule->combinedFullMark();
            $theory       = $mark ? (float) $mark->marks_obtained : null;
            $practical    = $mark && $mark->practical_marks !== null ? (float) $mark->practical_marks : null;
            $obtained     = $theory === null ? null : $theory + ($hasPractical ? (float) ($practical ?? 0) : 0.0);

            $grade = null;
            $gpa = 0.0;
            if (! $absent && $obtained !== null) {
                $pct = $full > 0 ? $obtained / $full * 100 : 0;
                $band = $this->gradeForPercentage($gradeScales, $pct);
                $grade = $band->name ?? null;
                $gpa = (float) ($band->gpa ?? 0);
            }

            // A failed practical fails the subject, so the grade has to reflect
            // it even when the combined percentage looks comfortable.
            $failedPaper = $theory !== null
                && ($theory < (float) $schedule->pass_mark
                    || ($hasPractical && (float) ($practical ?? 0) < (float) ($schedule->practical_pass_mark ?? 0)));

            return [
                'subject'        => $schedule->subject,
                'full_mark'      => $full,
                'pass_mark'      => (float) $schedule->pass_mark,
                'obtained'       => $obtained,
                'has_practical'  => $hasPractical,
                'theory'         => $theory,
                'practical'      => $hasPractical ? $practical : null,
                'practical_full' => $hasPractical ? (float) $schedule->practical_full_mark : null,
                'absent'         => $absent,
                'grade'          => $absent || $failedPaper ? 'F' : $grade,
                'gpa'            => $failedPaper ? 0.0 : $gpa,
            ];
        })->all();

        $classSize = ExamResult::where('exam_id', $examId)
            ->where('class_id', $result->class_id)->where('section_id', $result->section_id)
            ->count();

        return ['result' => $result, 'subjects' => $subjects, 'classSize' => $classSize];
    }

    /**
     * The tabulation sheet: every live student of a class/section as one
     * row, every scheduled subject as a column, for an already-computed
     * exam — the class-wide grid teachers submit/keep on record, as
     * opposed to progressReport()'s one-student-at-a-time report card.
     *
     * @return array{subjects: Collection<int,ExamSchedule>, rows: array<int,array{student: \Modules\AcademicCore\Models\Student, roll_no: ?int, marks: array<int,array{obtained: ?float, absent: bool}>, result: ?ExamResult}>}
     */
    public function tabulationSheet(int $examId, int $classId, int $sectionId): array
    {
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('subject')->orderBy('subject_id')->get();

        $students = StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')->orderBy('roll_no')->get();

        $marks = Mark::where('exam_id', $examId)
            ->whereIn('student_id', $students->pluck('student_id'))
            ->get()->groupBy('student_id');

        $results = ExamResult::where('exam_id', $examId)
            ->whereIn('student_id', $students->pluck('student_id'))
            ->get()->keyBy('student_id');

        $rows = $students->filter(fn ($r) => $r->student)->map(function ($record) use ($schedules, $marks, $results) {
            $studentMarks = $marks->get($record->student_id, collect())->keyBy('subject_id');

            $marksBySubject = $schedules->mapWithKeys(function ($schedule) use ($studentMarks) {
                $mark = $studentMarks->get($schedule->subject_id);

                return [$schedule->subject_id => [
                    'obtained' => $mark ? (float) $mark->marks_obtained : null,
                    'absent'   => $mark ? (bool) $mark->is_absent : true,
                ]];
            })->all();

            return [
                'student' => $record->student,
                'roll_no' => $record->roll_no,
                'marks'   => $marksBySubject,
                'result'  => $results->get($record->student_id),
            ];
        })->values()->all();

        return ['subjects' => $schedules, 'rows' => $rows];
    }
}
