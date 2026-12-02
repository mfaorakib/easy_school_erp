<?php

namespace Modules\Homework\Http\Controllers;

use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Support\GuardsRestore;
use Modules\Homework\Enums\NotebookKind;
use Modules\Homework\Models\NotebookCheck;
use Modules\Homework\Models\NotebookCheckStudent;
use Modules\Homework\Services\NotebookCheckService;

/**
 * Notebook (copy / khata) checks: record which class's notebooks a teacher checked, list them
 * per teacher / class, and keep the usual Active | Trash lifecycle.
 *
 * Permissions are the existing homework.* ones. A subject teacher (teacher role without an
 * admin role) sees and edits ONLY their own checks - on the list, by URL, and in bulk actions;
 * admin-level users see all of them.
 */
class NotebookCheckController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:homework.view', only: ['index', 'show', 'export']),
            new Middleware('permission:homework.create', only: ['create', 'store']),
            new Middleware('permission:homework.edit', only: ['edit', 'update']),
            new Middleware('permission:homework.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly NotebookCheckService $service) {}

    // ------------------------------------------------------------------ trash

    protected function trashModel(): string
    {
        return NotebookCheck::class;
    }

    /** Restore / force / bulk only ever reach rows the signed-in user may see. */
    protected function trashQuery(): Builder
    {
        return $this->service->visibleTo(NotebookCheck::query()->withTrashed(), auth()->user());
    }

    protected function trashName(Model $model): string
    {
        $model->loadMissing(['schoolClass', 'section', 'subject']);

        return $model->check_date?->format('d M Y').' · '.$model->schoolClass?->name.' '.$model->section?->name.' · '.$model->subject?->name;
    }

    protected function restoreConflict(Model $model): ?string
    {
        $dup = $this->service->duplicateOf($model->teacher_id, $model->check_date->toDateString(), $model->class_id, $model->section_id, $model->subject_id, $model->kind);

        return $dup ? __('p7.err_restore_duplicate') : null;
    }

    // ------------------------------------------------------------------- list

    public function index(Request $request)
    {
        $user = $request->user();

        $checks = $this->scopeTrash($this->filtered($request, $user), $request)
            ->latest('check_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $scoped = ! $this->service->seesAll($user);

        return view('homework::notebook.index', [
            'checks' => $checks,
            'scoped' => $scoped,
            'teachers' => $scoped ? [] : $this->service->staffOptions(),
            'classes' => SchoolClass::active()->orderBy('position')->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
            'kinds' => NotebookKind::options(),
        ]);
    }

    /** Every row the filters match (no paging), for the CSV / Excel / PDF download. */
    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $rows = $this->scopeTrash($this->filtered($request, $request->user()), $request)
            ->latest('check_date')->latest('id')->limit(5000)->get()
            ->map(fn (NotebookCheck $c) => [
                $c->check_date?->format('Y-m-d'),
                $c->teacher?->displayName(),
                $c->schoolClass?->name,
                $c->section?->name,
                $c->subject?->name,
                $c->kindLabel(),
                $c->total_students,
                $c->checked_count,
                $c->total_students > 0 ? round($c->checked_count * 100 / $c->total_students).'%' : '—',
                $c->remarks,
                $c->recorder?->name,
            ])->all();

        $headers = [
            __('ui.date'), __('ui.teacher'), __('ui.class'), __('ui.section'), __('ui.subject'), __('p7.kind'),
            __('p7.total_students'), __('p7.checked'), __('p7.checked_pct'), __('p7.remarks'), __('p7.recorded_by'),
        ];

        return match ($format) {
            'csv' => $exporter->csv(__('p7.title_index'), $headers, $rows),
            'excel' => $exporter->excel(__('p7.title_index'), $headers, $rows),
            'pdf' => $exporter->pdf(__('p7.title_index'), $headers, $rows),
        };
    }

    /** The list query, shared by index() and export(): own rows for a teacher, all for an admin, plus the filters. */
    private function filtered(Request $request, $user): Builder
    {
        $scoped = ! $this->service->seesAll($user);

        return $this->service->visibleTo(NotebookCheck::query(), $user)
            ->with(['teacher.user:id,name', 'schoolClass', 'section', 'subject', 'recorder'])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['teacher.full_name', 'subject.name', 'schoolClass.name', 'section.name', 'remarks']))
            // The teacher filter is an admin tool: `&&` would hand the closure `true`, not the id, so test the id itself.
            ->when($scoped ? null : ($request->integer('teacher_id') ?: null), fn ($q, $id) => $q->where('teacher_id', $id))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->when($request->integer('section_id'), fn ($q, $id) => $q->where('section_id', $id))
            ->when($request->integer('subject_id'), fn ($q, $id) => $q->where('subject_id', $id))
            ->when(NotebookKind::tryFrom((string) $request->query('kind')), fn ($q, $kind) => $q->where('kind', $kind->value))
            ->between($this->date($request, 'from'), $this->date($request, 'to'));
    }

    // ------------------------------------------------------------------- show

    public function show(Request $request, NotebookCheck $check)
    {
        $this->authorizeOwn($check);

        $check->load(['teacher', 'schoolClass', 'section', 'subject', 'recorder']);

        $students = $check->students()->with('student')->orderBy('id')
            ->paginate(TableQuery::perPage($request, 50))->withQueryString();

        $rolls = $students->isEmpty() ? collect() : StudentRecord::live()
            ->where('class_id', $check->class_id)->where('section_id', $check->section_id)
            ->whereIn('student_id', $students->pluck('student_id'))
            ->pluck('roll_no', 'student_id');

        return view('homework::notebook.show', [
            'check' => $check,
            'students' => $students,
            'rolls' => $rolls,
            'statusCounts' => $check->students()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'hasDetail' => $students->total() > 0,
        ]);
    }

    // ----------------------------------------------------------------- record

    public function create(Request $request)
    {
        $sel = $this->selection($request);

        return view('homework::notebook.form', $this->formData(new NotebookCheck, $sel));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(true), $this->messages());

        $check = $this->service->create($request->user(), $data);

        return redirect()->route('homework.notebook.index')
            ->with('status', __('p7.recorded', ['checked' => $check->checked_count, 'total' => $check->total_students]));
    }

    public function edit(NotebookCheck $check)
    {
        $this->authorizeOwn($check);

        $check->load(['teacher', 'schoolClass', 'section', 'subject']);

        return view('homework::notebook.form', $this->formData($check, [
            'date' => $check->check_date->toDateString(),
            'kind' => $check->kind,
            'teacher_id' => $check->teacher_id,
            'class_id' => $check->class_id,
            'section_id' => $check->section_id,
            'subject_id' => $check->subject_id,
        ]));
    }

    public function update(Request $request, NotebookCheck $check)
    {
        $this->authorizeOwn($check);

        $data = $request->validate($this->rules(false), $this->messages());

        $this->service->update($request->user(), $check, $data);

        return redirect()->route('homework.notebook.index')->with('status', __('p7.updated'));
    }

    public function destroy(NotebookCheck $check)
    {
        $this->authorizeOwn($check);

        $check->delete();

        return redirect()->route('homework.notebook.index')->with('status', __('kit.trashed', ['name' => $this->trashName($check)]));
    }

    // ---------------------------------------------------------------- helpers

    /** A subject teacher cannot open, change or delete somebody else's check by guessing its URL. */
    private function authorizeOwn(NotebookCheck $check): void
    {
        abort_unless($this->service->mayAccess($check, auth()->user()), 403);
    }

    /**
     * What the top "select" form of the record screen asked for, narrowed to what this user may
     * pick (a hand-edited query string cannot load another teacher's class roster).
     *
     * @return array{date:string,kind:string,teacher_id:?int,class_id:?int,section_id:?int,subject_id:?int}
     */
    private function selection(Request $request): array
    {
        $user = $request->user();
        $scoped = ! $this->service->seesAll($user);
        $myStaff = $this->service->staffIdOf($user);

        $teacherId = $scoped ? $myStaff : ($request->integer('teacher_id') ?: $myStaff);
        if (! $scoped && $teacherId && ! array_key_exists($teacherId, $this->service->staffOptions())) {
            $teacherId = null;
        }

        $classId = $request->integer('class_id') ?: null;
        if ($classId && ! array_key_exists($classId, $this->service->classOptions($myStaff, $scoped))) {
            $classId = null;
        }

        $sectionId = $request->integer('section_id') ?: null;
        if ($sectionId && ! array_key_exists($sectionId, $this->service->sectionOptions($classId, $myStaff, $scoped))) {
            $sectionId = null;
        }

        $subjectId = $request->integer('subject_id') ?: null;
        if ($subjectId && ! $this->subjectAllowed($subjectId, $classId, $sectionId, $teacherId, $scoped)) {
            $subjectId = null;
        }

        return [
            'date' => $this->date($request, 'date') ?? now()->toDateString(),
            'kind' => NotebookKind::tryFrom((string) $request->query('kind'))?->value ?? NotebookKind::Classwork->value,
            'teacher_id' => $teacherId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
        ];
    }

    private function subjectAllowed(int $subjectId, ?int $classId, ?int $sectionId, ?int $teacherId, bool $scoped): bool
    {
        $options = $this->service->subjectOptions($classId, $sectionId, $teacherId, $scoped);

        return array_key_exists($subjectId, $options)
            || collect($options)->contains(fn ($group) => is_array($group) && array_key_exists($subjectId, $group));
    }

    /** @return array<string,mixed> */
    private function formData(NotebookCheck $check, array $sel): array
    {
        $user = auth()->user();
        $scoped = ! $this->service->seesAll($user);
        $myStaff = $this->service->staffIdOf($user);
        $editing = $check->exists;

        $roster = null;
        $rows = collect();
        $duplicate = null;

        if ($sel['class_id'] && $sel['section_id'] && $sel['subject_id'] && $sel['teacher_id']) {
            $roster = $this->service->roster($sel['class_id'], $sel['section_id']);

            if ($editing) {
                $rows = $check->students()->get()->keyBy('student_id');
                $missing = $rows->keys()->diff($roster->pluck('student.id'));
                if ($missing->isNotEmpty()) {
                    // A student who has since left the roll but has a row on this very check stays editable.
                    $roster = $roster->concat(
                        Student::withTrashed()->whereIn('id', $missing)->get(['id', 'admission_no', 'full_name', 'first_name', 'last_name'])
                            ->map(fn ($s) => ['student' => $s, 'roll_no' => null])
                    )->values();
                }
            } else {
                $duplicate = $this->service->duplicateOf($sel['teacher_id'], $sel['date'], $sel['class_id'], $sel['section_id'], $sel['subject_id'], $sel['kind']);
            }
        }

        $hasRows = $editing && $rows->isNotEmpty();
        $year = AcademicYear::find(Context::academicYearId());

        return [
            'check' => $check,
            'sel' => $sel,
            'scoped' => $scoped,
            'editing' => $editing,
            'teachers' => $scoped ? [] : $this->service->staffOptions(),
            'classes' => $this->service->classOptions($myStaff, $scoped),
            'sections' => $this->service->sectionOptions($sel['class_id'], $myStaff, $scoped),
            'subjects' => $this->service->subjectOptions($sel['class_id'], $sel['section_id'], $sel['teacher_id'], $scoped),
            'kinds' => NotebookKind::options(),
            'statuses' => NotebookCheckStudent::statusOptions(),
            'roster' => $roster,
            'rows' => $rows,
            'mode' => old('mode', $editing ? ($hasRows ? 'detail' : 'quick') : 'detail'),
            'duplicate' => $duplicate,
            // The date picker only offers days that can be recorded: inside the year, and not in the future.
            'minDate' => $year?->start_date?->toDateString() ?? '2000-01-01',
            'maxDate' => min(now()->toDateString(), $year?->end_date?->toDateString() ?? now()->toDateString()),
            'noStaff' => $scoped && ! $myStaff,
            'noAssignments' => $scoped && $myStaff && $this->service->assignmentsOf($myStaff)->isEmpty(),
        ];
    }

    /** @return array<string,mixed> */
    private function rules(bool $creating): array
    {
        $year = Context::academicYearId();
        $inYear = fn (string $table) => Rule::exists($table, 'id')->whereNull('deleted_at')
            ->when($year, fn ($r) => $r->where('academic_year_id', $year));

        $rules = [
            'check_date' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(NotebookKind::values())],
            'mode' => ['required', Rule::in(['detail', 'quick'])],
            'checked_count' => ['nullable', 'required_if:mode,quick', 'integer', 'min:0', 'max:100000'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'array', 'max:2000'],
            'status.*' => ['required', Rule::in(NotebookCheckStudent::STATUSES)],
            'remark' => ['nullable', 'array', 'max:2000'],
            'remark.*' => ['nullable', 'string', 'max:255'],
            'marks' => ['nullable', 'array', 'max:2000'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'grade' => ['nullable', 'array', 'max:2000'],
            'grade.*' => ['nullable', 'string', 'max:10'],
        ];

        if ($creating) {
            $rules += [
                'teacher_id' => ['nullable', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
                'class_id' => ['required', 'integer', $inYear('classes')],
                'section_id' => ['required', 'integer', $inYear('sections')],
                'subject_id' => ['required', 'integer', $inYear('subjects')],
            ];
        }

        return $rules;
    }

    /** @return array<string,string> */
    private function messages(): array
    {
        return [
            'check_date.before_or_equal' => __('p7.err_future_date'),
            'checked_count.required_if' => __('p7.err_count_required'),
        ];
    }

    /** A strict YYYY-MM-DD from the query string, or null. */
    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
