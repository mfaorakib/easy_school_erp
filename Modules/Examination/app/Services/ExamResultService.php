<?php

namespace Modules\Examination\Services;

use App\Core\Support\Context;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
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
 *   - rank within class/section by total marks (passers first); equal standings share a position
 */
class ExamResultService
{
    /**
     * Live students of a class/section with their mark for one subject.
     * If the subject's assignment for this class+section is restricted to a
     * stream (student_group_id set — e.g. Physics for Science only), the
     * roster only lists students in that group; a subject with no group
     * restriction still lists everyone, exactly as before groups existed.
     */
    public function marksRoster(int $examId, int $classId, int $sectionId, int $subjectId): array
    {
        $students = StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')->orderBy('roll_no')->get();

        $requiredGroupId = SubjectAssignment::where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId)
            ->value('student_group_id');

        if ($requiredGroupId) {
            $students = $students->filter(fn ($r) => optional($r->student)->student_group_id === $requiredGroupId)->values();
        }

        $marks = Mark::where('exam_id', $examId)->where('subject_id', $subjectId)
            ->whereIn('student_id', $students->pluck('student_id'))
            ->get()->keyBy('student_id');

        return $students->map(fn ($r) => [
            'student' => $r->student,
            'roll_no' => $r->roll_no,
            'marks' => optional($marks->get($r->student_id))->marks_obtained,
            'practical' => optional($marks->get($r->student_id))->practical_marks,
            'absent' => (bool) optional($marks->get($r->student_id))->is_absent,
        ])->filter(fn ($x) => $x['student'])->values()->all();
    }

    /** Save marks for one exam/class/section/subject. $rows = [student_id => ['marks'=>, 'practical'=>, 'absent'=>]]. */
    public function saveMarks(int $examId, int $classId, int $sectionId, int $subjectId, array $rows): int
    {
        $yearId = Context::academicYearId();

        // Marks are posted as student_id => mark, so a hand-crafted POST could
        // file a mark for a student who isn't in this class/section at all —
        // or, for a stream-restricted subject, a student outside that group.
        // Keep only students actually enrolled (and, if the subject is
        // group-restricted, actually in that group) — same guard the
        // attendance roster uses, extended for streams.
        $enrolledQuery = StudentRecord::live()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId);

        $requiredGroupId = SubjectAssignment::where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId)
            ->value('student_group_id');

        if ($requiredGroupId) {
            $enrolledQuery->whereHas('student', fn ($q) => $q->where('student_group_id', $requiredGroupId));
        }

        $enrolled = $enrolledQuery->pluck('student_id')->all();

        $rows = array_intersect_key($rows, array_flip($enrolled));

        return DB::transaction(function () use ($examId, $classId, $sectionId, $subjectId, $rows, $yearId) {
            $n = 0;
            foreach ($rows as $studentId => $row) {
                $isAbsent = ! empty($row['absent']);
                $blank = fn ($v) => $v === null || $v === '';

                // A cell left empty means "not entered yet", not zero. Storing 0 here made
                // a student who simply had no mark typed look like they had sat the paper
                // and scored nothing - and hid them from the compute-time warning about
                // missing marks, which looks for a missing row.
                if (! $isAbsent && $blank($row['marks'] ?? null) && $blank($row['practical'] ?? null)) {
                    Mark::where('exam_id', $examId)->where('student_id', (int) $studentId)
                        ->where('subject_id', $subjectId)->delete();

                    continue;
                }

                // A cleared cell soft-deletes its row, but the (exam, student, subject) unique
                // index still covers it - so typing the mark again has to bring that row back
                // rather than insert a second one (which failed with a 500).
                $mark = Mark::withTrashed()->firstOrNew(['exam_id' => $examId, 'student_id' => (int) $studentId, 'subject_id' => $subjectId]);
                if ($mark->trashed()) {
                    $mark->restore();
                }
                $mark->fill([
                    'class_id' => $classId,
                    'section_id' => $sectionId,
                    'marks_obtained' => $row['marks'] ?? 0,
                    // null, not 0: "this subject has no practical" and "sat
                    // it and scored nothing" must stay distinguishable, or
                    // every theory-only subject would look like a zero.
                    'practical_marks' => ($row['practical'] ?? null) === null || $row['practical'] === ''
                        ? null
                        : (float) $row['practical'],
                    'is_absent' => $isAbsent,
                    'academic_year_id' => $yearId,
                ])->save();
                $n++;
            }

            return $n;
        });
    }

    /**
     * Students missing a Mark row for at least one of the exam's scheduled
     * subjects, keyed by student_id => [subject names]. A subject with no
     * Mark row at all reads as "absent" once results are computed (see
     * resultFor()), silently failing an otherwise-passing student — so
     * compute callers should surface this instead of computing over it.
     */
    public function missingMarks(int $examId, int $classId, int $sectionId): Collection
    {
        $schedules = ExamSchedule::with('subject:id,name')
            ->where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->get()->keyBy('subject_id');

        if ($schedules->isEmpty()) {
            return collect();
        }

        // Same roster computeResults() uses, so this pre-check and the
        // computation it guards can never disagree about who is in the class.
        $students = $this->examRoll($examId, $classId, $sectionId)
            ->with('student:id,full_name,student_group_id')
            ->get()->keyBy('student_id');

        $subjectGroups = $this->subjectGroupsFor($classId, $sectionId);

        $marked = Mark::where('exam_id', $examId)
            ->whereIn('student_id', $students->keys())
            ->get()->groupBy('student_id')
            ->map(fn ($rows) => $rows->pluck('subject_id')->all());

        $missing = collect();
        foreach ($students as $studentId => $record) {
            $applicable = $this->schedulesFor($schedules->keys(), $subjectGroups, optional($record->student)->student_group_id);
            $have = $marked->get($studentId, []);
            $absent = $applicable->diff($have);
            if ($absent->isEmpty()) {
                continue;
            }
            $missing->put($studentId, [
                'name' => optional($record->student)->full_name ?? "#{$studentId}",
                'subjects' => $absent->map(fn ($subjectId) => optional($schedules->get($subjectId)->subject)->name ?? "#{$subjectId}")->values(),
            ]);
        }

        return $missing;
    }

    /**
     * Who belongs in this exam's results for a class/section: everyone still on
     * the roll, plus any student already promoted out who actually sat THIS exam
     * (has a mark or a stored result for it).
     *
     * Results belong to the roll that sat the exam, so a plain live() filter is
     * wrong: once a class is promoted it finds nobody and a recompute of an old
     * exam would quietly do nothing. But taking every record, promoted or not, is
     * wrong the other way: an exam created after promotion would pull in students
     * who had already left the class, who can't be given marks (the marks roster
     * only lists the live roll), and so would be scored as absent and ranked among
     * the real class. Requiring that they sat the exam keeps both cases right.
     * The global academic-year scope still limits this to one year's roll.
     */
    private function examRoll(int $examId, int $classId, int $sectionId): Builder
    {
        $sat = Mark::where('exam_id', $examId)->select('student_id')
            ->union(ExamResult::where('exam_id', $examId)->select('student_id'));

        return StudentRecord::query()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->where(fn ($q) => $q->where(fn ($live) => $live->live())->orWhereIn('student_id', $sat));
    }

    /** subject_id => student_group_id for every group-restricted assignment in a class+section (unset subjects apply to everyone). */
    private function subjectGroupsFor(int $classId, int $sectionId): Collection
    {
        return SubjectAssignment::where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->whereNotNull('student_group_id')
            ->pluck('student_group_id', 'subject_id');
    }

    /** Of the given scheduled subject ids, the ones that actually apply to a student in $studentGroupId (null-safe: ungrouped students/subjects always match). */
    private function schedulesFor(Collection $subjectIds, Collection $subjectGroups, ?int $studentGroupId): Collection
    {
        return $subjectIds->filter(function ($subjectId) use ($subjectGroups, $studentGroupId) {
            $requiredGroupId = $subjectGroups->get($subjectId);

            return $requiredGroupId === null || $requiredGroupId === $studentGroupId;
        })->values();
    }

    /** Recompute and store results for every live student of a class/section. */
    public function computeResults(int $examId, int $classId, int $sectionId): int
    {
        $yearId = Context::academicYearId();
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->get()->keyBy('subject_id');

        if ($schedules->isEmpty()) {
            return 0;
        }

        $students = $this->examRoll($examId, $classId, $sectionId)
            ->with('student:id,student_group_id')
            ->get()->keyBy('student_id');

        $subjectGroups = $this->subjectGroupsFor($classId, $sectionId);

        $marks = Mark::where('exam_id', $examId)
            ->whereIn('student_id', $students->keys())
            ->get()->groupBy('student_id');

        // Loaded once for the whole batch rather than once per student per
        // subject — GradeScale is a small, rarely-changing lookup table, so
        // re-querying it inside resultFor()'s loop (previously ~1 query per
        // subject per student — 16,000+ wasted queries school-wide at exam
        // time) bought nothing but cost a lot.
        $gradeScales = GradeScale::orderByDesc('mark_from')->get();

        $computed = collect();
        foreach ($students as $studentId => $record) {
            // A student outside a subject's stream never had marks scheduled
            // for it — leaving it in would count it as a missed/failed
            // subject (and inflate total_full_mark) for someone who was
            // never meant to sit it.
            $applicableIds = $this->schedulesFor($schedules->keys(), $subjectGroups, optional($record->student)->student_group_id);
            // Collection::only() is Eloquent's — it filters by each model's
            // primary key, not the keyBy('subject_id') key, so it silently
            // drops/mismatches rows whenever a schedule's own id differs from
            // its subject_id. filter() respects the keyBy key instead.
            $studentSchedules = $schedules->filter(fn ($schedule, $subjectId) => $applicableIds->contains($subjectId));
            $computed->push($this->resultFor($studentId, $studentSchedules, $marks->get($studentId) ?? collect(), $gradeScales));
        }

        // Merit order: passers ranked before failers, then by total marks desc
        // within each group — a failed subject shouldn't let a higher raw total
        // outrank a student who actually passed the exam.
        // An explicit comparator, not sortBy()'s array form: that form expects
        // [column, direction] pairs, so a list of bare closures silently
        // applied only the first one — every passer kept insertion order and
        // the printed merit position was meaningless.
        $ranked = $computed
            ->sort(fn ($a, $b) => [$a['is_pass'] ? 0 : 1, -$a['total_marks']]
                              <=> [$b['is_pass'] ? 0 : 1, -$b['total_marks']])
            ->values();

        return DB::transaction(function () use ($ranked, $examId, $classId, $sectionId, $yearId) {
            // Standard competition ranking: students level on the same standing (both
            // passed/failed, same total) share one position and the next position skips
            // ahead -- 1, 2, 2, 4 -- rather than splitting a tie by insertion order.
            $position = 0;
            $shared = 0;
            $previous = null;
            foreach ($ranked as $r) {
                $position++;
                $standing = ($r['is_pass'] ? '1' : '0').'|'.number_format((float) $r['total_marks'], 2, '.', '');
                if ($standing !== $previous) {
                    $shared = $position;
                    $previous = $standing;
                }
                ExamResult::withTrashed()->updateOrCreate(
                    ['exam_id' => $examId, 'student_id' => $r['student_id']],
                    [
                        'class_id' => $classId,
                        'section_id' => $sectionId,
                        'total_marks' => $r['total_marks'],
                        'total_full_mark' => $r['total_full_mark'],
                        'gpa' => $r['gpa'],
                        'grade' => $r['grade'],
                        'is_pass' => $r['is_pass'],
                        'position' => $shared,
                        'academic_year_id' => $yearId,
                    ],
                );
            }

            return $ranked->count();
        });
    }

    /** The grade row a percentage falls into, from an already-loaded set (no query). */
    private function gradeForPercentage(Collection $gradeScales, float $percentage): ?GradeScale
    {
        // The highest band whose lower bound has been reached, not "the band whose range
        // contains the number": bands are whole-number ranges (A is 70-79, A+ starts at
        // 80), so 79.5% sat in the gap between them and a passing subject scored 0 points.
        return $gradeScales->sortByDesc(fn ($g) => (float) $g->mark_from)
            ->first(fn ($g) => $percentage >= (float) $g->mark_from);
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
        $totalFull = 0.0;
        $points = [];
        $failed = false;

        foreach ($schedules as $subjectId => $schedule) {
            $mark = $marksBySubject->get($subjectId);

            // A subject with a practical is marked out of theory + practical, and
            // the two are graded together -- Physics 75 + 25 is one subject worth
            // 100, not two subjects. combinedFullMark() keeps that in one place.
            $hasPractical = $schedule->hasPractical();
            $full = $schedule->combinedFullMark();
            $theoryPass = (float) $schedule->pass_mark;
            $practicalPass = (float) ($schedule->practical_pass_mark ?? 0);

            $theoryObtained = $mark ? (float) $mark->marks_obtained : 0.0;
            $practicalObtained = $mark ? (float) ($mark->practical_marks ?? 0) : 0.0;
            $obtained = $theoryObtained + ($hasPractical ? $practicalObtained : 0.0);
            $absent = $mark ? (bool) $mark->is_absent : true; // no mark entered = not sat

            $totalMarks += $absent ? 0 : $obtained;
            $totalFull += $full;

            // Both papers have to be passed on their own: scoring full marks in
            // theory does not carry a failed practical, which is how the boards
            // treat it.
            $failedPaper = $theoryObtained < $theoryPass
                || ($hasPractical && $practicalObtained < $practicalPass);

            if ($absent || $failedPaper) {
                $failed = true;
                $points[] = 0.0;
            } else {
                $pct = $full > 0 ? $obtained / $full * 100 : 0;
                $points[] = (float) ($this->gradeForPercentage($gradeScales, $pct)->gpa ?? 0);
            }
        }

        // Overall GPA = simple average of subject GPA points; overall grade comes
        // from the GPA band (reference behaviour), not the raw percentage.
        $gpa = $failed ? 0.0 : round(array_sum($points) / max(count($points), 1), 2);
        $grade = $failed ? 'F' : ($this->gradeForGpa($gradeScales, $gpa)->name ?? null);

        return [
            'student_id' => $studentId,
            'total_marks' => round($totalMarks, 2),
            'total_full_mark' => round($totalFull, 2),
            'gpa' => $gpa,
            'grade' => $grade,
            'is_pass' => ! $failed,
        ];
    }

    /**
     * One student's full progress report (report card) for an already-
     * computed exam: subject-wise marks/grade, the overall result row, and
     * class size — everything the print view needs, in one call.
     *
     * @return array{result: ExamResult, subjects: array<int,array{subject: Subject, full_mark: float, pass_mark: float, obtained: ?float, absent: bool, grade: ?string, gpa: float}>, classSize: int}|null
     */
    public function progressReport(int $examId, int $studentId): ?array
    {
        // The placement is eager-loaded here because the report card prints
        // the class/section this exam was sat in. Reading it off the student's
        // current enrollment instead breaks after promotion, when that
        // enrollment is no longer "live".
        $result = ExamResult::with(['schoolClass', 'section'])
            ->where('exam_id', $examId)->where('student_id', $studentId)->first();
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
            $full = $schedule->combinedFullMark();
            $theory = $mark ? (float) $mark->marks_obtained : null;
            $practical = $mark && $mark->practical_marks !== null ? (float) $mark->practical_marks : null;
            $obtained = $theory === null ? null : $theory + ($hasPractical ? (float) ($practical ?? 0) : 0.0);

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
                'subject' => $schedule->subject,
                'full_mark' => $full,
                'pass_mark' => (float) $schedule->pass_mark,
                'obtained' => $obtained,
                'has_practical' => $hasPractical,
                'theory' => $theory,
                'practical' => $hasPractical ? $practical : null,
                'practical_full' => $hasPractical ? (float) $schedule->practical_full_mark : null,
                'absent' => $absent,
                'grade' => $absent || $failedPaper ? 'F' : $grade,
                'gpa' => $failedPaper ? 0.0 : $gpa,
            ];
        })->all();

        $classSize = ExamResult::where('exam_id', $examId)
            ->where('class_id', $result->class_id)->where('section_id', $result->section_id)
            ->count();

        return ['result' => $result, 'subjects' => $subjects, 'classSize' => $classSize];
    }

    /**
     * The tabulation sheet: every student enrolled in a class/section as one
     * row, every scheduled subject as a column, for an already-computed
     * exam — the class-wide grid teachers submit/keep on record, as
     * opposed to progressReport()'s one-student-at-a-time report card.
     *
     * @return array{subjects: Collection<int,ExamSchedule>, rows: array<int,array{student: Student, roll_no: ?int, marks: array<int,array{obtained: ?float, absent: bool}>, result: ?ExamResult}>}
     */
    public function tabulationSheet(int $examId, int $classId, int $sectionId): array
    {
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('subject')->orderBy('subject_id')->get();

        // Deliberately NOT live() alone: a tabulation sheet is the record of who sat
        // this exam, so it must keep printing after those students are promoted
        // (promotion flips is_promote, which live() filters out and which used
        // to empty this sheet at exactly the time of year it gets printed).
        // The global academic-year scope still confines this to one year, so
        // the same class/section cannot pull in another year's roll.
        // The same roll the results use: still on the roll, or sat THIS exam. Listing
        // every record the class ever had printed students who had left before the exam
        // existed as "Absent" in every subject.
        $students = $this->examRoll($examId, $classId, $sectionId)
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

                // Theory + practical, the same combination rule resultFor() and
                // progressReport() use. Printing theory alone made a practical
                // subject's cell disagree with the row's own total.
                $theory = $mark ? (float) $mark->marks_obtained : null;
                $practical = $mark && $mark->practical_marks !== null ? (float) $mark->practical_marks : null;

                return [$schedule->subject_id => [
                    'obtained' => $theory === null
                        ? null
                        : $theory + ($schedule->hasPractical() ? (float) ($practical ?? 0) : 0.0),
                    'absent' => $mark ? (bool) $mark->is_absent : true,
                ]];
            })->all();

            return [
                'student' => $record->student,
                'roll_no' => $record->roll_no,
                'marks' => $marksBySubject,
                'result' => $results->get($record->student_id),
            ];
        })->values()->all();

        return ['subjects' => $schedules, 'rows' => $rows];
    }
}
