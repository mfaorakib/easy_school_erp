<?php

namespace Modules\Examination\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\AcademicCore\Models\Student;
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
            'eiin' => data_get($board, 'eiin'),
            'board' => data_get($board, 'board'),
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
            // Trashed rows count too: the database allows one registration per student
            // per sitting whether or not it was removed, so a candidate who was taken
            // off and is now being registered again has to come back as the same row
            // (it used to try a second insert and fail with a 500).
            $existing = BoardRegistration::withTrashed()
                ->where('student_id', $record->student_id)
                ->forSitting($examType, $examYear)
                ->first();

            if ($existing) {
                if (! $existing->trashed()) {
                    continue;
                }

                $existing->restore();
                $existing->update(['status' => 'pending'] + array_filter([
                    'group_name' => $overrides['group_name'] ?? null,
                    'session' => $overrides['session'] ?? null,
                ], fn ($v) => $v !== null));
                $count++;

                continue;
            }

            BoardRegistration::create([
                'student_id' => $record->student_id,
                'academic_year_id' => Context::academicYearId(),
                'exam_type' => $examType,
                'exam_year' => $examYear,
                'board' => $overrides['board'] ?? $info['board'],
                'group_name' => $overrides['group_name'] ?? null,
                'session' => $overrides['session'] ?? null,
                'centre_name' => $overrides['centre_name'] ?? $info['centre_name'],
                'centre_code' => $overrides['centre_code'] ?? $info['centre_code'],
                'status' => 'pending',
                'created_by' => Auth::id(),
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
    public function candidates(string $examType, int $examYear, ?int $classId = null, bool $trashed = false, ?string $search = null): Collection
    {
        $registrations = BoardRegistration::with(['student.guardian'])
            ->forSitting($examType, $examYear)
            ->when($trashed, fn ($q) => $q->onlyTrashed())
            ->when(filled($search), function ($q) use ($search) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $search)).'%';

                $q->where(fn ($w) => $w
                    ->where('registration_no', 'like', $like)
                    ->orWhere('board_roll', 'like', $like)
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', $like)->orWhere('admission_no', 'like', $like)));
            })
            ->get();

        $this->attachEnrolments($registrations);

        // Filtered on the enrolment the candidate holds (live, or the last one after
        // promotion/graduation) rather than only a live one: candidates are normally
        // graduated right after they register, and a live-only filter made the whole
        // class vanish from the list and from the board's data sheet.
        return $registrations
            ->when($classId, fn ($c) => $c->filter(fn ($r) => $r->getRelation('enrolment')?->class_id === $classId))
            ->sortBy(fn ($r) => $r->board_roll ?: $r->student?->admission_no)
            ->values();
    }

    /**
     * Which class a board sitting is taken from, as the class's number: "Class 10", "X",
     * "Ten" and "১০" all read 10. Null when the name carries no recognisable number
     * (a custom name such as "Science A"), in which case nothing can be said about it.
     */
    public function classLevel(string $name): ?int
    {
        // Bengali digits to Latin.
        $name = strtr($name, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        if (preg_match('/(?<!\d)(\d{1,2})(?!\d)/', $name, $m)) {
            return (int) $m[1];
        }

        $words = [
            'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8,
            'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
            'xii' => 12, 'xi' => 11, 'ix' => 9, 'viii' => 8, 'vii' => 7, 'vi' => 6, 'iv' => 4, 'iii' => 3, 'ii' => 2,
            'x' => 10, 'v' => 5, 'i' => 1,
        ];

        foreach (preg_split('/[^a-z]+/i', strtolower($name), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if (isset($words[$token])) {
                return $words[$token];
            }
        }

        return null;
    }

    /**
     * Whether a class can sit a given board examination: SSC/Dakhil are taken from class
     * 9-10, JSC from 8, HSC/Alim from 11-12. A class whose name carries no number cannot be
     * judged, so it is allowed (the school named it its own way).
     *
     * @return array{ok: bool, level: ?int, expected: list<int>}
     */
    public function sittingFitsClass(string $examType, string $className): array
    {
        $expected = BoardRegistration::SITTING_LEVELS[$examType] ?? [];
        $level = $this->classLevel($className);

        return [
            'ok' => $level === null || $expected === [] || in_array($level, $expected, true),
            'level' => $level,
            'expected' => $expected,
        ];
    }

    /**
     * Gives each registration the class/section/roll its student holds: the live
     * enrolment while there is one, otherwise the most recent one. One query for the
     * whole list.
     */
    private function attachEnrolments(Collection $registrations): void
    {
        // Across every year and without the year scope on the class/section lookups:
        // a sitting from a past session must still name the class its candidate was in.
        $records = StudentRecord::allYears()
            ->whereIn('student_id', $registrations->pluck('student_id'))
            ->with([
                'schoolClass' => fn ($q) => $q->withoutGlobalScopes(),
                'section' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');

        foreach ($registrations as $registration) {
            $own = $records->get($registration->student_id, collect());
            $sameYear = $own->where('academic_year_id', $registration->academic_year_id);
            $pool = $sameYear->isNotEmpty() ? $sameYear : $own;

            $registration->setRelation('enrolment', $pool->firstWhere('is_promote', false) ?? $pool->last());
        }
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
            $record = $r->getRelation('enrolment');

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
        $registration = BoardRegistration::with('student')
            ->where('student_id', $studentId)
            ->when($examType, fn ($q) => $q->where('exam_type', $examType))
            ->when($examYear, fn ($q) => $q->where('exam_year', $examYear))
            ->latest('exam_year')
            ->first();

        // `exams` carries no date column, so order by the exam's own id — which
        // is the order the school created them in, i.e. chronological in practice.
        // An exam that has since been deleted must not keep printing on a board
        // transcript as a nameless failed paper.
        $results = ExamResult::with('exam.type')
            ->where('student_id', $studentId)
            ->get()
            ->filter(fn ($result) => $result->exam !== null)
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
                'subject' => $m->subject?->name ?? '—',
                'obtained' => (float) $m->marks_obtained + (float) ($m->practical_marks ?? 0),
                'theory' => (float) $m->marks_obtained,
                'practical' => $m->practical_marks === null ? null : (float) $m->practical_marks,
                'absent' => (bool) $m->is_absent,
            ])->values();

            return [
                'exam' => $result->exam?->name ?? '—',
                'gpa' => (float) $result->gpa,
                'grade' => $result->grade,
                'total' => (float) $result->total_marks,
                'full' => (float) $result->total_full_mark,
                'is_pass' => (bool) $result->is_pass,
                'subjects' => $subjects,
            ];
        })->values();

        return [
            'school' => $this->schoolBoardInfo(),
            'student' => $registration?->student ?? Student::find($studentId),
            'registration' => $registration,
            'exams' => $exams,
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
