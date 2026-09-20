<?php

namespace Modules\Examination\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\BoardRegistration;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\Mark;
use Modules\Settings\Services\SettingsService;

/**
 * Public board examination support: registering candidates, producing the data
 * sheet a board asks for, and the GPA-5 transcript.
 *
 * The GPA maths is NOT reimplemented here — ExamResultService already computes
 * subject points, the overall GPA and the "F if any subject fails" rule exactly
 * as the Bangladeshi GPA-5 system requires, and the seeded grade scale is that
 * system (A+ = 5.00 at 80%, F below 33%). This service only reads those results
 * and presents them in board format, so a transcript can never disagree with
 * the marksheet the school already issued.
 */
class BoardService
{
    public function __construct(private readonly SettingsService $settings) {}

    /** The school's own board identity, printed on every transcript/export. */
    public function schoolBoardInfo(): array
    {
        $board = $this->settings->group('board');
        $general = $this->settings->group('general');

        return [
            'school_name' => data_get($general, 'school_name') ?: config('app.name'),
            'eiin'        => data_get($board, 'eiin'),
            'board'       => data_get($board, 'board'),
            'school_code' => data_get($board, 'school_code'),
            'centre_name' => data_get($board, 'centre_name'),
            'centre_code' => data_get($board, 'centre_code'),
        ];
    }

    /**
     * Register every live student of a class/section for a sitting.
     *
     * Idempotent per (student, exam_type, exam_year) — the same guard the DB
     * unique index enforces — so re-running after adding a few students only
     * creates the missing rows instead of erroring on the whole batch.
     * Centre details default from the school's board settings.
     */
    public function registerClass(string $examType, int $examYear, ?int $classId, ?int $sectionId, array $overrides = []): int
    {
        $records = StudentRecord::live()
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->get();

        $info = $this->schoolBoardInfo();
        $count = 0;

        foreach ($records as $record) {
            $exists = BoardRegistration::where('student_id', $record->student_id)
                ->forSitting($examType, $examYear)
                ->exists();

            if ($exists) {
                continue;
            }

            BoardRegistration::create([
                'student_id'       => $record->student_id,
                'academic_year_id' => Context::academicYearId(),
                'exam_type'        => $examType,
                'exam_year'        => $examYear,
                'board'            => $overrides['board'] ?? $info['board'],
                'group_name'       => $overrides['group_name'] ?? null,
                'session'          => $overrides['session'] ?? null,
                'centre_name'      => $overrides['centre_name'] ?? $info['centre_name'],
                'centre_code'      => $overrides['centre_code'] ?? $info['centre_code'],
                'status'           => 'pending',
                'created_by'       => Auth::id(),
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * The candidate list for one sitting, with the student details a board form
     * asks for. Used by both the screen and the CSV/Excel export, so the two can
     * never drift apart.
     */
    public function candidates(string $examType, int $examYear, ?int $classId = null): Collection
    {
        return BoardRegistration::with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'student.guardian'])
            ->forSitting($examType, $examYear)
            ->when($classId, fn ($q) => $q->whereHas(
                'student.liveRecord',
                fn ($r) => $r->where('class_id', $classId)
            ))
            ->get()
            ->sortBy(fn ($r) => $r->board_roll ?: $r->student?->admission_no)
            ->values();
    }

    /**
     * The board data sheet: fixed columns in a fixed order, which is what makes
     * it usable for bulk registration/form-fill submission.
     *
     * @return array{headers: array<int,string>, rows: array<int, array<int, string>>}
     */
    public function exportSheet(string $examType, int $examYear, ?int $classId = null): array
    {
        $headers = [
            'Registration no', 'Board roll', 'Student name', 'Father name', 'Mother name',
            'Date of birth', 'Gender', 'Class', 'Section', 'Roll', 'Group',
            'Session', 'Board', 'Centre code', 'Status',
        ];

        $rows = $this->candidates($examType, $examYear, $classId)->map(function ($r) {
            $record = $r->student?->liveRecord?->first();

            return [
                (string) ($r->registration_no ?? ''),
                (string) ($r->board_roll ?? ''),
                (string) ($r->student?->full_name ?? ''),
                (string) ($r->student?->guardian?->father_name ?? ''),
                (string) ($r->student?->guardian?->mother_name ?? ''),
                (string) ($r->student?->date_of_birth?->format('Y-m-d') ?? ''),
                (string) ($r->student?->gender?->name ?? ''),
                (string) ($record?->schoolClass?->name ?? ''),
                (string) ($record?->section?->name ?? ''),
                (string) ($record?->roll_no ?? ''),
                (string) ($r->group_name ?? ''),
                (string) ($r->session ?? ''),
                (string) ($r->board ?? ''),
                (string) ($r->centre_code ?? ''),
                (string) $r->status,
            ];
        })->all();

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * Everything a GPA-5 transcript prints for one student: the school's board
     * identity, the student's registration for the sitting, and each exam's
     * subject-level grades plus the overall GPA.
     *
     * Reads ExamResult/Mark as computed by ExamResultService rather than
     * recalculating, so the transcript always matches the issued marksheet.
     */
    public function transcript(int $studentId, ?string $examType = null, ?int $examYear = null): array
    {
        $registration = BoardRegistration::with('student.liveRecord.schoolClass', 'student.liveRecord.section')
            ->where('student_id', $studentId)
            ->when($examType, fn ($q) => $q->where('exam_type', $examType))
            ->when($examYear, fn ($q) => $q->where('exam_year', $examYear))
            ->latest('exam_year')
            ->first();

        // `exams` carries no date column, so order by the exam's own id — which
        // is the order the school created them in, i.e. chronological in practice.
        $results = ExamResult::with('exam.type')
            ->where('student_id', $studentId)
            ->get()
            ->sortBy('exam_id');

        $marks = Mark::with('subject')
            ->where('student_id', $studentId)
            ->get()
            ->groupBy('exam_id');

        $exams = $results->map(function ($result) use ($marks) {
            // The transcript prints the subject total (theory + practical), the
            // same figure the exam total is built from -- printing theory alone
            // would make the subject rows fail to add up to the total beside them.
            $subjects = ($marks->get($result->exam_id) ?? collect())->map(fn ($m) => [
                'subject'   => $m->subject?->name ?? '—',
                'obtained'  => (float) $m->marks_obtained + (float) ($m->practical_marks ?? 0),
                'theory'    => (float) $m->marks_obtained,
                'practical' => $m->practical_marks === null ? null : (float) $m->practical_marks,
                'absent'    => (bool) $m->is_absent,
            ])->values();

            return [
                'exam'     => $result->exam?->name ?? '—',
                'gpa'      => (float) $result->gpa,
                'grade'    => $result->grade,
                'total'    => (float) $result->total_marks,
                'full'     => (float) $result->total_full_mark,
                'is_pass'  => (bool) $result->is_pass,
                'subjects' => $subjects,
            ];
        })->values();

        return [
            'school'       => $this->schoolBoardInfo(),
            'student'      => $registration?->student ?? \Modules\AcademicCore\Models\Student::find($studentId),
            'registration' => $registration,
            'exams'        => $exams,
        ];
    }

    /** Sittings that actually have candidates — drives the screen's pickers. */
    public function sittings(): Collection
    {
        return BoardRegistration::selectRaw('exam_type, exam_year, COUNT(*) as total')
            ->groupBy('exam_type', 'exam_year')
            ->orderByDesc('exam_year')
            ->get();
    }

    /** Exams available to show on a transcript (for the picker). */
    public function exams(): Collection
    {
        return Exam::with('type')->latest('id')->get();
    }
}
