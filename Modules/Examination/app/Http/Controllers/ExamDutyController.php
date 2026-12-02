<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Services\ExamDutyService;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\Classroom;

/**
 * The exam duty log: every invigilation / guard duty ever assigned, filterable, with the Active | Trash
 * tabs, and the actions that record whether the teacher turned up (which is what Payroll pays on).
 *
 * The roster is built on the duty board (ExamDutyBoardController); this is the list, the one-off
 * add/edit forms and the attend / absent / cancel buttons.
 */
class ExamDutyController extends Controller implements HasMiddleware
{
    use ManagesTrash { bulk as protected trashBulk; }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index', 'show', 'export']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update', 'mark', 'bulkMark']),
            new Middleware('permission:examination.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly ExamDutyService $service) {}

    protected function trashModel(): string
    {
        return ExamDuty::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->teacher?->full_name ?? '#'.$model->teacher_id).' — '.($model->duty_date?->format('d M Y') ?? '');
    }

    public function index(Request $request)
    {
        $duties = $this->scopeTrash($this->filtered($request)->with(['exam', 'teacher', 'classroom']), $request)
            ->orderByDesc('duty_date')->orderBy('start_time')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('examination::duties.index', [
            'duties' => $duties,
            'exams' => Exam::orderBy('name')->pluck('name', 'id'),
            'teachers' => $this->teacherOptions(),
            'rooms' => Classroom::orderBy('room_no')->pluck('room_no', 'id'),
            'statuses' => $this->statusOptions(),
            'roles' => $this->roleOptions(),
        ]);
    }

    public function show(ExamDuty $duty)
    {
        $duty->load(['exam', 'teacher.designation', 'classroom', 'recorder']);

        return view('examination::duties.show', [
            'duty' => $duty,
            'roles' => $this->roleOptions(),
            'statuses' => $this->statusOptions(),
            'conflicts' => $duty->status === ExamDuty::STATUS_CANCELLED ? []
                : $this->service->conflicts($duty->teacher_id, $duty->duty_date->toDateString(), substr((string) $duty->start_time, 0, 5), substr((string) $duty->end_time, 0, 5), $duty->id),
        ]);
    }

    public function create(Request $request)
    {
        return view('examination::duties.form', $this->formData(new ExamDuty([
            'exam_id' => $request->integer('exam_id') ?: null,
            'duty_date' => $request->query('date'),
            'role' => 'invigilator',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->create($this->validated($request));

        return redirect()->route('exam.duties.index')->with('status', __('p8.duty_saved'));
    }

    public function edit(ExamDuty $duty)
    {
        return view('examination::duties.form', $this->formData($duty));
    }

    public function update(Request $request, ExamDuty $duty): RedirectResponse
    {
        $this->service->update($duty, $this->validated($request, $duty));

        return redirect()->route('exam.duties.show', $duty)->with('status', __('p8.duty_updated'));
    }

    public function destroy(ExamDuty $duty): RedirectResponse
    {
        $name = $this->trashName($duty->load('teacher'));
        $duty->delete();

        return redirect()->route('exam.duties.index')->with('status', __('kit.trashed', ['name' => $name]));
    }

    /** Record attended / absent / cancelled (or put it back to assigned). */
    public function mark(Request $request, ExamDuty $duty): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(ExamDuty::STATUSES)]])['status'];

        $this->service->mark($duty, $status);

        return back()->with('status', __('p8.duty_marked', ['status' => __('p8.status_'.$status)]));
    }

    /** The same, for the ticked rows. */
    public function bulkMark(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([ExamDuty::STATUS_ATTENDED, ExamDuty::STATUS_ABSENT, ExamDuty::STATUS_CANCELLED])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['ids.required' => __('kit.bulk_none')]);

        $done = 0;
        $skipped = 0;
        foreach (ExamDuty::whereKey($data['ids'])->get() as $duty) {
            if ($duty->status === $data['status']) {
                $skipped++;

                continue;
            }
            try {
                $this->service->mark($duty, $data['status']);
                $done++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        $back = back()->with('status', __('p8.n_duties_marked', ['n' => $done, 'status' => __('p8.status_'.$data['status'])]));

        return $skipped > 0 ? $back->with('error', __('kit.bulk_skipped', ['n' => $skipped])) : $back;
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $rows = $this->filtered($request)->with(['exam', 'teacher', 'classroom'])
            ->orderBy('duty_date')->orderBy('start_time')->orderBy('id')->limit(5000)->get()
            ->map(fn (ExamDuty $d) => [
                $d->exam?->name,
                $d->duty_date?->format('Y-m-d'),
                $d->timeLabel(),
                $d->shift,
                $d->classroom?->room_no,
                $d->teacher?->full_name,
                __('p8.role_'.$d->role),
                __('p8.status_'.$d->status),
                $d->notes,
            ])->all();

        return $exporter->{$format}(__('p8.duty_log'), [
            __('ui.exam'), __('ui.date'), __('p8.time'), __('p8.shift'), __('ui.room'), __('ui.staff'), __('ui.role'), __('ui.status'), __('ui.notes'),
        ], $rows);
    }

    /** Bulk delete / restore / force, with the same behaviour as the single actions. */
    public function bulk(Request $request): RedirectResponse
    {
        return $this->trashBulk($request);
    }

    /** The log's query, shared by the list and its export. */
    private function filtered(Request $request): Builder
    {
        $date = $request->query('date');

        return ExamDuty::query()
            ->when($request->integer('exam_id'), fn ($q, $v) => $q->where('exam_id', $v))
            ->when($request->integer('teacher_id'), fn ($q, $v) => $q->where('teacher_id', $v))
            ->when($request->integer('classroom_id'), fn ($q, $v) => $q->where('classroom_id', $v))
            ->when(is_string($date) && strtotime($date) !== false && $date !== '', fn ($q) => $q->whereDate('duty_date', $date))
            ->when(in_array($request->query('status'), ExamDuty::STATUSES, true), fn ($q) => $q->where('status', $request->query('status')))
            ->when(in_array($request->query('role'), ExamDuty::ROLES, true), fn ($q) => $q->where('role', $request->query('role')))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['teacher.full_name', 'teacher.staff_no', 'classroom.room_no', 'exam.name', 'shift', 'notes']));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ExamDuty $duty = null): array
    {
        // A duty somebody has attended is what the honorarium was raised for: who and in what capacity is fixed.
        $locked = $duty?->isAttended() ?? false;

        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'duty_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'shift' => ['nullable', 'string', 'max:60'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->whereNull('deleted_at')],
            'teacher_id' => $locked ? ['prohibited'] : ['required', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'role' => $locked ? ['prohibited'] : ['required', Rule::in(ExamDuty::ROLES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'end_time.after' => __('p8.end_after_start'),
            'teacher_id.prohibited' => __('p8.locked_after_attended'),
            'role.prohibited' => __('p8.locked_after_attended'),
        ]);

        return $data;
    }

    /** @return array<string, mixed> */
    private function formData(ExamDuty $duty): array
    {
        return [
            'duty' => $duty,
            'exams' => Exam::orderBy('name')->pluck('name', 'id'),
            'teachers' => $this->teacherOptions(),
            'rooms' => Classroom::orderBy('room_no')->pluck('room_no', 'id'),
            'roles' => $this->roleOptions(),
        ];
    }

    /** @return array<int, string> */
    private function teacherOptions(): array
    {
        return Staff::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'staff_no'])
            ->mapWithKeys(fn ($s) => [$s->id => $s->full_name.($s->staff_no ? ' ('.$s->staff_no.')' : '')])->all();
    }

    /** @return array<string, string> */
    private function statusOptions(): array
    {
        return collect(ExamDuty::STATUSES)->mapWithKeys(fn ($s) => [$s => __('p8.status_'.$s)])->all();
    }

    /** @return array<string, string> */
    private function roleOptions(): array
    {
        return collect(ExamDuty::ROLES)->mapWithKeys(fn ($r) => [$r => __('p8.role_'.$r)])->all();
    }
}
