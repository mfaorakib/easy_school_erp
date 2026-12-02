<?php

namespace Modules\Printing\Services;

use App\Support\ExamTime;
use App\Support\School;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Builder\Models\SiteSetting;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamSeatAssignment;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Examination\Services\ExamRoutineService;
use Modules\Foundation\Services\SettingService;

/**
 * Builds the data behind the exam ADMIT CARDS (read-only).
 *
 * One card per student: who they are, their class's exam routine (the same rows the
 * printed routine and the guardian portal show, via ExamRoutineService) and - when the
 * exam has a seat plan - the room, bench and seat they were given.
 *
 * Everything is loaded in a handful of queries for the whole batch (students + guardians,
 * enrolments, one routine per class-section, the seat assignments), never per student, so
 * a 300-card section costs the same number of queries as a 3-card one.
 */
class AdmitCardService
{
    /**
     * Most schedule lines a card can carry and still share an A4 page with a second card.
     * A longer routine prints one card to a page instead of being cut off.
     */
    public const MAX_ROWS_SHARED = 7;

    public function __construct(private ExamRoutineService $routine) {}

    /**
     * @param  list<int>  $studentIds  in the order the cards should print
     * @return array{
     *     exam: Exam, session: ?string, school: array{name:string,address:?string,logo:?string},
     *     cards: list<array<string,mixed>>, missing: list<string>, skipped: int
     * }
     *               `missing` names the class-sections that have no exam schedule (no card is made for them),
     *               `skipped` counts students who could not be printed (no current class).
     */
    public function build(Exam $exam, array $studentIds): array
    {
        $exam->loadMissing(['type', 'academicYear']);

        $ids = array_values(array_unique(array_map('intval', $studentIds)));

        $students = Student::with('guardian')->whereIn('id', $ids)->get()->keyBy('id');

        $records = StudentRecord::live()
            ->whereIn('student_id', $ids)
            ->with(['schoolClass', 'section'])
            ->orderBy('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->first());

        $routines = $this->routinesFor($exam, $records);
        $seats = $this->seatsFor($exam, $ids);

        $cards = [];
        $missing = [];
        $skipped = 0;

        foreach ($ids as $id) {
            $student = $students->get($id);
            $record = $records->get($id);

            if (! $student || ! $record) {
                $skipped++;

                continue;
            }

            $key = $this->pairKey($record);
            $rows = $routines[$key] ?? [];

            if ($rows === []) {
                $missing[$key] = trim(optional($record->schoolClass)->name.' / '.optional($record->section)->name, ' /');

                continue;
            }

            $guardian = $student->guardian;
            $seat = $seats->get($id);

            $cards[] = [
                'name' => (string) $student->full_name,
                'initial' => School::initial($student->full_name),
                'photo' => $this->mediaUrl($student->photo),
                'class' => optional($record->schoolClass)->name,
                'section' => optional($record->section)->name,
                'roll' => $record->roll_no,
                'admission_no' => $student->admission_no,
                'guardian' => $guardian?->father_name ?: $guardian?->guardian_name ?: $guardian?->mother_name,
                'schedule' => $rows,
                'has_room' => collect($rows)->contains(fn ($r) => filled($r['room'])),
                'seat' => $seat ? [
                    'room' => optional($seat->classroom)->room_no,
                    'bench' => $seat->bench_no,
                    'seat' => $seat->seat_no,
                ] : null,
            ];
        }

        return [
            'exam' => $exam,
            'session' => optional($exam->academicYear)->title,
            'school' => $this->school(),
            'cards' => $cards,
            'missing' => array_values($missing),
            'skipped' => $skipped,
        ];
    }

    /**
     * What the picker tells the clerk before they print: whether this class-section has papers
     * scheduled in the exam, and whether a seat plan exists to put seats on the cards.
     *
     * @return array{schedule_rows:int, has_seat_plan:bool}
     */
    public function readiness(int $examId, int $classId, int $sectionId): array
    {
        return [
            'schedule_rows' => ExamSchedule::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('section_id', $sectionId)
                ->count(),
            'has_seat_plan' => ExamSeatPlan::where('exam_id', $examId)->exists(),
        ];
    }

    /**
     * Groups the cards into printed sheets: `$perSheet` cards to a page (1 or 2), except a card
     * with a long routine, which always gets a page of its own.
     *
     * @param  list<array<string,mixed>>  $cards
     * @return list<list<array<string,mixed>>>
     */
    public function sheets(array $cards, int $perSheet): array
    {
        $perSheet = $perSheet === 1 ? 1 : 2;
        $sheets = [];
        $open = [];

        foreach ($cards as $card) {
            if ($perSheet === 1 || count($card['schedule']) > self::MAX_ROWS_SHARED) {
                if ($open !== []) {
                    $sheets[] = $open;
                    $open = [];
                }
                $sheets[] = [$card];

                continue;
            }

            $open[] = $card;
            if (count($open) === 2) {
                $sheets[] = $open;
                $open = [];
            }
        }

        if ($open !== []) {
            $sheets[] = $open;
        }

        return $sheets;
    }

    /** @return array<string, list<array<string,mixed>>> routine rows keyed by "class-section" */
    private function routinesFor(Exam $exam, Collection $records): array
    {
        $out = [];

        foreach ($records as $record) {
            $key = $this->pairKey($record);
            if (array_key_exists($key, $out)) {
                continue;
            }

            $out[$key] = $this->rows($this->routine->forClass($exam->id, (int) $record->class_id, (int) $record->section_id));
        }

        return $out;
    }

    /**
     * The printable lines of one class's routine: a line per paper, plus a line for the practical
     * when it sits on its own day (the same rule the printed exam routine follows).
     *
     * @return list<array<string,mixed>>
     */
    private function rows(Collection $schedule): array
    {
        $rows = [];

        foreach ($schedule as $s) {
            $subject = optional($s->subject)->name ?? '—';

            $rows[] = [
                'subject' => $subject,
                'date' => $s->exam_date?->format('d M Y') ?? '—',
                'day' => $this->dayName($s->exam_date),
                'time' => ExamTime::range($s->start_time, $s->end_time),
                'room' => $s->room ?: null,
                'practical' => false,
            ];

            if ($s->hasPractical() && $s->practical_date) {
                $rows[] = [
                    'subject' => $subject.' ('.__('ui.practical').')',
                    'date' => $s->practical_date->format('d M Y'),
                    'day' => $this->dayName($s->practical_date),
                    'time' => ExamTime::range($s->practical_start_time, $s->practical_end_time),
                    'room' => null,
                    'practical' => true,
                ];
            }
        }

        return $rows;
    }

    private function dayName($date): string
    {
        return $date ? __('p1.day_'.$date->dayOfWeek) : '—';
    }

    /** @return Collection<int, ExamSeatAssignment> keyed by student id; empty when the exam has no seat plan */
    private function seatsFor(Exam $exam, array $ids): Collection
    {
        $plan = ExamSeatPlan::where('exam_id', $exam->id)->first();

        if (! $plan) {
            return collect();
        }

        return ExamSeatAssignment::where('exam_seat_plan_id', $plan->id)
            ->whereIn('student_id', $ids)
            ->with('classroom')
            ->get()
            ->keyBy('student_id');
    }

    private function pairKey(StudentRecord $record): string
    {
        return $record->class_id.'-'.$record->section_id;
    }

    /** @return array{name:string,address:?string,logo:?string} */
    private function school(): array
    {
        $address = null;
        $logo = null;

        try {
            $address = app(SettingService::class)->get('address');
        } catch (\Throwable) {
            // Settings table missing - fall through to the website's address.
        }

        try {
            $site = SiteSetting::query()->orderBy('id')->first();
            if (! is_string($address) || trim($address) === '') {
                $address = $site?->address;
            }
            $logo = $this->mediaUrl($site?->logo_path);
        } catch (\Throwable) {
            // No site settings yet - the card simply has no logo/address line.
        }

        return [
            'name' => School::name(),
            'address' => is_string($address) && trim($address) !== '' ? trim($address) : null,
            'logo' => $logo,
        ];
    }

    /**
     * A file on the public disk as a URL both the browser and the PDF renderer can load (BanglaPdf
     * turns /storage/ URLs into direct file reads). A file that is not actually there gives null,
     * so the card falls back to the initial avatar instead of a broken image - and the PDF
     * renderer is never sent off to fetch a URL that cannot be served.
     */
    private function mediaUrl(?string $path): ?string
    {
        if (blank($path) || str_contains($path, '..')) {
            return null;
        }

        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        return Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null;
    }
}
