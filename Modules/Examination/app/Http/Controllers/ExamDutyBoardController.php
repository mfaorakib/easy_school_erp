<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Services\ExamDutyService;
use Modules\HumanResource\Models\Staff;

/**
 * The duty board: pick an exam, a date and a sitting (start–end) and see every room with a teacher box
 * beside it. Teachers who are already on a duty or teaching a class at that time are flagged in the box,
 * and refused on save with the reason — so the roster for a whole day is filled in on one screen.
 */
class ExamDutyBoardController extends Controller implements HasMiddleware
{
    /** Posts that are not a room (gate, corridor, hall): extra rows under the rooms. */
    private const POST_ROWS = 3;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['show']),
            new Middleware('permission:examination.create', only: ['store']),
        ];
    }

    public function __construct(private readonly ExamDutyService $service) {}

    public function show(Request $request)
    {
        $exams = Exam::orderBy('name')->pluck('name', 'id');
        $exam = $request->integer('exam_id') ? Exam::find($request->integer('exam_id')) : null;

        $date = $this->cleanDate($request->query('date'));
        $dates = $exam ? $this->service->examDates($exam) : [];
        $date ??= $dates[0] ?? null;

        $start = $this->cleanTime($request->query('start_time'));
        $end = $this->cleanTime($request->query('end_time'));
        if ($exam && $date && (! $start || ! $end)) {
            [$defaultStart, $defaultEnd] = $this->service->defaultTimes($exam, $date);
            $start ??= $defaultStart;
            $end ??= $defaultEnd;
        }

        $ready = $exam && $date && $start && $end && $end > $start;

        $rooms = collect();
        $busy = [];
        $existing = collect();
        if ($ready) {
            $rooms = $this->service->roomsFor($exam);
            $busy = $this->service->busyMap($date, $start, $end);
            $existing = ExamDuty::query()->activeDuties()->with(['teacher', 'classroom'])
                ->where('exam_id', $exam->id)->whereDate('duty_date', $date)
                ->orderBy('start_time')->orderBy('classroom_id')->orderBy('id')->get();
        }

        return view('examination::duties.board', [
            'exams' => $exams,
            'exam' => $exam,
            'date' => $date,
            'dates' => $dates,
            'start' => $start,
            'end' => $end,
            'shift' => (string) $request->query('shift', ''),
            'ready' => $ready,
            'rooms' => $rooms,
            'postRows' => self::POST_ROWS,
            'teacherOptions' => $ready ? $this->teacherOptions($busy) : [],
            'busyCount' => count($busy),
            'existing' => $existing,
            'existingByRoom' => $existing->groupBy(fn (ExamDuty $d) => $d->classroom_id ?? 0),
            'roles' => collect(ExamDuty::ROLES)->mapWithKeys(fn ($r) => [$r => __('p8.role_'.$r)])->all(),
        ]);
    }

    /**
     * Save every row that has a teacher in it. All or nothing: one teacher who is busy (or put in two
     * rooms at once) stops the whole save, and the error says which row.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'duty_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'shift' => ['nullable', 'string', 'max:60'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.teacher_id' => ['nullable', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'rows.*.classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->whereNull('deleted_at')],
            'rows.*.role' => ['nullable', Rule::in(ExamDuty::ROLES)],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ], ['end_time.after' => __('p8.end_after_start')]);

        $rows = collect($data['rows'])->filter(fn ($r) => ! empty($r['teacher_id']));

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['rows' => __('p8.board_nobody_chosen')]);
        }

        $created = DB::transaction(function () use ($rows, $data) {
            $errors = [];
            $seen = [];

            foreach ($rows as $i => $row) {
                $teacherId = (int) $row['teacher_id'];

                // The same person cannot be put in two rooms for the same sitting in one save.
                if (isset($seen[$teacherId])) {
                    $errors["rows.$i.teacher_id"] = __('p8.teacher_twice');

                    continue;
                }
                $seen[$teacherId] = true;

                $conflicts = $this->service->conflicts($teacherId, $data['duty_date'], $data['start_time'], $data['end_time']);
                if ($conflicts !== []) {
                    $errors["rows.$i.teacher_id"] = __('p8.teacher_busy').' '.implode(' ', array_column($conflicts, 'label'));
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $n = 0;
            foreach ($rows as $row) {
                $this->service->create([
                    'exam_id' => $data['exam_id'],
                    'duty_date' => $data['duty_date'],
                    'shift' => $data['shift'] ?? null,
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'classroom_id' => ($row['classroom_id'] ?? null) ?: null,
                    'teacher_id' => (int) $row['teacher_id'],
                    'role' => ($row['role'] ?? null) ?: 'invigilator',
                    'notes' => $row['notes'] ?? null,
                ]);
                $n++;
            }

            return $n;
        });

        return redirect()->route('exam.duties.board', [
            'exam_id' => $data['exam_id'], 'date' => $data['duty_date'],
            'start_time' => $data['start_time'], 'end_time' => $data['end_time'], 'shift' => $data['shift'] ?? '',
        ])->with('status', __('p8.board_saved', ['n' => $created]));
    }

    /**
     * Teachers for the dropdowns, each flagged when busy at the chosen time.
     *
     * @param  array<int, string>  $busy
     * @return array<int, string>
     */
    private function teacherOptions(array $busy): array
    {
        return Staff::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'staff_no'])
            ->mapWithKeys(fn ($s) => [$s->id => $s->full_name.($s->staff_no ? ' ('.$s->staff_no.')' : '')
                .(isset($busy[$s->id]) ? ' — '.__('p8.busy_flag').': '.$busy[$s->id] : '')])->all();
    }

    private function cleanDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
    }

    private function cleanTime(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : null;
    }
}
