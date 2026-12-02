<?php

namespace Modules\Printing\Services;

use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Builder\Models\SiteSetting;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Examination\Models\GradeScale;
use Modules\Examination\Models\Mark;
use Modules\Examination\Services\SeatPlanService;
use Modules\Fees\Services\FeeService;

/**
 * Builds the data behind the printable exam & fee documents (marksheet,
 * tabulation, progress card, fee statement, seat plan) from the existing
 * modules. Read-only.
 */
class PrintService
{
    public function __construct(private FeeService $fees, private SeatPlanService $seatPlans) {}

    public function schoolName(): string
    {
        return \App\Support\School::name();
    }

    /**
     * Every student live in a class + section, in roll order - what "print the whole section"
     * means. The pickers are paginated, so a page of ticks can never mean "everyone".
     *
     * @return list<int>
     */
    public function sectionStudentIds(int $classId, int $sectionId): array
    {
        return StudentRecord::live()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->orderBy('roll_no')
            ->limit(300)
            ->pluck('student_id')
            ->filter()
            ->unique()
            ->values()
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function grade(float $obtained, float $full, bool $absent): array
    {
        if ($absent || $full <= 0) {
            return ['grade' => $absent ? 'Abs' : '—', 'pass' => false];
        }
        $pct = $obtained / $full * 100;
        $g = GradeScale::forPercentage($pct);

        return ['grade' => $g->name ?? '—', 'pass' => (bool) $g];
    }

    /**
     * The enrollment to print on an exam document: the one matching where this
     * student's result says the exam was sat, falling back to their current
     * enrollment if no result was computed.
     *
     * Reading liveRecord() instead breaks after promotion, when the enrollment
     * that sat the exam is no longer the "live" one -- which is exactly when
     * last year's marksheets get printed.
     */
    private function examRecordFor(Student $student, int $examId): ?StudentRecord
    {
        $result = ExamResult::where('exam_id', $examId)
            ->where('student_id', $student->id)
            ->first();

        if ($result) {
            $record = StudentRecord::withTrashed()
                ->where('student_id', $student->id)
                ->where('class_id', $result->class_id)
                ->where('section_id', $result->section_id)
                ->where('academic_year_id', $result->academic_year_id)
                ->with(['schoolClass', 'section'])
                ->first();

            if ($record) {
                return $record;
            }
        }

        return $student->currentRecord();
    }

    /** One student's marksheet for one exam. */
    public function marksheet(int $examId, int $studentId): array
    {
        $exam = Exam::with('type')->findOrFail($examId);
        $student = Student::findOrFail($studentId);

        // The placement this exam was sat in, taken from the result row.
        // liveRecord() alone went blank the moment the student was promoted --
        // and with no $record the schedule filter below fell away too, so the
        // marksheet silently listed every class's subjects.
        $record = $this->examRecordFor($student, $examId);

        $schedules = ExamSchedule::where('exam_id', $examId)
            ->when($record, fn ($q) => $q->where('class_id', $record->class_id)->where('section_id', $record->section_id))
            ->with('subject')->get();

        $marks = Mark::where('exam_id', $examId)->where('student_id', $studentId)->get()->keyBy('subject_id');

        $rows = $schedules->map(function ($sc) use ($marks) {
            $m = $marks->get($sc->subject_id);
            $absent = $m ? (bool) $m->is_absent : true;

            // The printed marksheet has to agree with the computed result, so it
            // adds the practical in the same way ExamResultService does -- and
            // fails the subject if either paper is below its own pass mark.
            $hasPractical = $sc->hasPractical();
            $theory = $m ? (float) $m->marks_obtained : 0.0;
            $practical = $m ? (float) ($m->practical_marks ?? 0) : 0.0;
            $obtained = $theory + ($hasPractical ? $practical : 0.0);
            $full = $sc->combinedFullMark();

            $passed = ! $absent
                && $theory >= (float) $sc->pass_mark
                && (! $hasPractical || $practical >= (float) ($sc->practical_pass_mark ?? 0));

            $g = $this->grade($obtained, $full, $absent);

            return [
                'subject' => optional($sc->subject)->name,
                'full' => $full,
                'pass' => (float) $sc->pass_mark,
                'obtained' => $absent ? null : $obtained,
                'has_practical' => $hasPractical,
                'theory' => $absent ? null : $theory,
                'practical' => $absent || ! $hasPractical ? null : $practical,
                'practical_full' => $hasPractical ? (float) $sc->practical_full_mark : null,
                'grade' => $g['grade'],
                'is_pass' => $passed,
            ];
        })->all();

        $result = ExamResult::where('exam_id', $examId)->where('student_id', $studentId)->first();

        return [
            'exam' => $exam,
            'student' => $student,
            'record' => $record,
            'rows' => $rows,
            'result' => $result,
        ];
    }

    /** A whole class/section's result grid for one exam. */
    public function tabulation(int $examId, int $classId, int $sectionId): array
    {
        $exam = Exam::with('type')->findOrFail($examId);
        $subjects = ExamSchedule::where('exam_id', $examId)->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('subject')->get();

        // Not live(): this sheet is the record of who sat the exam, so it must
        // keep printing after that class is promoted. The global academic-year
        // scope still confines it to a single year's roll.
        $records = StudentRecord::query()->where('class_id', $classId)->where('section_id', $sectionId)
            ->with(['student', 'schoolClass', 'section'])->orderBy('roll_no')->get()
            ->filter(fn ($r) => $r->student !== null);

        $studentIds = $records->pluck('student_id');
        $marks = Mark::where('exam_id', $examId)->whereIn('student_id', $studentIds)->get()
            ->groupBy('student_id')->map(fn ($g) => $g->keyBy('subject_id'));
        $results = ExamResult::where('exam_id', $examId)->whereIn('student_id', $studentIds)->get()->keyBy('student_id');

        $rows = $records->map(function ($r) use ($subjects, $marks, $results) {
            $mine = $marks->get($r->student_id) ?? collect();
            $cells = [];
            foreach ($subjects as $sc) {
                $m = $mine->get($sc->subject_id);
                // Show the subject total (theory + practical) so a column adds up
                // to the row total the result carries.
                $cells[$sc->subject_id] = $m
                    ? ((bool) $m->is_absent
                        ? 'A'
                        : (string) ((float) $m->marks_obtained + ($sc->hasPractical() ? (float) ($m->practical_marks ?? 0) : 0.0)))
                    : '—';
            }
            $res = $results->get($r->student_id);

            return [
                'roll' => $r->roll_no,
                'student' => $r->student,
                'cells' => $cells,
                'total' => $res ? (float) $res->total_marks : null,
                'gpa' => $res ? (float) $res->gpa : null,
                'grade' => $res->grade ?? '—',
                'position' => $res->position ?? null,
            ];
        })->all();

        $first = $records->first();

        return [
            'exam' => $exam,
            'class' => optional(optional($first)->schoolClass)->name,
            'section' => optional(optional($first)->section)->name,
            'subjects' => $subjects,
            'rows' => $rows,
        ];
    }

    /** A student's term-by-term progress across the year's exams. */
    public function progressCard(int $studentId): array
    {
        $student = Student::findOrFail($studentId);
        // currentRecord(): falls back to the most recent enrollment, so a
        // promoted or graduated student's document still names a class and roll.
        $record = $student->currentRecord();

        $results = ExamResult::where('student_id', $studentId)->with('exam.type')->get();
        $terms = $results->map(fn ($r) => [
            'exam' => optional($r->exam)->name,
            'total' => (float) $r->total_marks,
            'full' => (float) $r->total_full_mark,
            'gpa' => (float) $r->gpa,
            'grade' => $r->grade,
            'pass' => (bool) $r->is_pass,
        ])->all();

        $overall = $results->count() ? round($results->avg('gpa'), 2) : 0.0;

        return ['student' => $student, 'record' => $record, 'terms' => $terms, 'overall_gpa' => $overall];
    }

    /** A student's fee statement / invoice. */
    public function invoice(int $studentId): array
    {
        $student = Student::findOrFail($studentId);
        // currentRecord(): falls back to the most recent enrollment, so a
        // promoted or graduated student's document still names a class and roll.
        $record = $student->currentRecord();
        $ledger = $this->fees->studentLedger($studentId);

        $net = 0.0;
        $paid = 0.0;
        $due = 0.0;
        foreach ($ledger as $line) {
            $net += $line['balance']['net'];
            $paid += $line['balance']['settled'];
            $due += $line['balance']['due'];
        }

        return [
            'student' => $student,
            'record' => $record,
            'ledger' => $ledger,
            'totals' => ['net' => round($net, 2), 'paid' => round($paid, 2), 'due' => round($due, 2)],
        ];
    }

    /** One room's seating chart for an exam (or every room in the plan when $classroomId is null). */
    public function seatPlan(int $examId, ?int $classroomId = null): array
    {
        $exam = Exam::with('type')->findOrFail($examId);
        $plan = ExamSeatPlan::where('exam_id', $examId)->with('rooms.classroom')->first();

        if (! $plan) {
            return ['exam' => $exam, 'plan' => null, 'rooms' => []];
        }

        $planRooms = $classroomId
            ? $plan->rooms->where('classroom_id', $classroomId)
            : $plan->rooms;

        $rooms = $planRooms->map(fn ($r) => [
            'classroom' => $r->classroom,
            'assignments' => $this->seatPlans->assignmentsForRoom($plan, $r->classroom_id),
        ])->values()->all();

        return ['exam' => $exam, 'plan' => $plan, 'rooms' => $rooms];
    }
}
