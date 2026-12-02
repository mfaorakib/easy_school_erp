<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use App\Core\Concerns\ResolvesAcademicYear;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Modules\AcademicCore\Models\Concerns\CareRecord;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentCareService;
use Modules\AcademicCore\Support\CareAccess;
use Modules\Foundation\Support\GuardsRestore;

/**
 * The shared shape of every student-care record: a paginated, filterable, exportable list with an
 * Active | Trash tab (all students, or one via ?student_id=), and per-student create / view / edit /
 * delete pages nested under /academic/students/{student}/care/{kind}.
 *
 * A concrete controller says WHICH model it manages (model(), key()), how to validate it (rules()),
 * how to filter and export its list, and which fields show on its detail page. Access is decided
 * by CareAccess: studentcare.view/create/edit/delete, plus studentcare.health for the safety records.
 */
abstract class CareController extends Controller implements HasMiddleware
{
    use GuardsRestore, ResolvesAcademicYear, ReturnsToCaller;

    /** Writing this record also needs studentcare.health (see CareAccess::SAFETY). */
    public const SAFETY = false;

    /** The record carries academic_year_id, so its list offers a session filter. */
    public const YEAR = false;

    public static function middleware(): array
    {
        $middleware = [
            new Middleware('permission:studentcare.view', only: ['index', 'show', 'export']),
            new Middleware('permission:studentcare.create', only: ['create', 'store']),
            new Middleware('permission:studentcare.edit', only: ['edit', 'update']),
            new Middleware('permission:studentcare.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];

        if (static::SAFETY) {
            $middleware[] = new Middleware('permission:studentcare.health', only: ['create', 'store', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk']);
        }

        return $middleware;
    }

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** The route segment and language key of this record type: visits, meetings, ... */
    abstract protected function key(): string;

    /** @return array<string, mixed> validation rules for one record */
    abstract protected function rules(Request $request, Student $student, ?Model $record): array;

    /** The column the date filter and the default ordering use. */
    abstract protected function dateColumn(): string;

    /** @return list<string> columns (and "relation.column") the list search looks in */
    abstract protected function searchColumns(): array;

    /** @return array<string, scalar|null> label => value for the detail page */
    abstract protected function detail(Model $record): array;

    /** @return list<string> column headings of the export (only record types with an export route need them) */
    protected function exportHeaders(): array
    {
        return [];
    }

    /** @return list<scalar|null> */
    protected function exportRow(Model $record): array
    {
        return [];
    }

    protected function trashModel(): string
    {
        return $this->model();
    }

    protected function trashName(Model $model): string
    {
        return $model->careLabel();
    }

    /** Relations the list (and the export) eager-load. */
    protected function with(): array
    {
        return ['student:id,full_name,admission_no', 'recorder:id,name'];
    }

    /** Narrow a query to what the signed-in user may read at all (meetings hide confidential notes). */
    protected function restrict(Builder $query): Builder
    {
        return $query;
    }

    /** Record-specific list filters on top of student / date / session. */
    protected function applyFilters(Builder $query, Request $request): void {}

    /** Extra variables for the list view. */
    protected function listData(Request $request): array
    {
        return [];
    }

    /** Extra variables for the create / edit form. */
    protected function formData(Student $student, Model $record): array
    {
        return [];
    }

    /** Defaults of a new record's form. */
    protected function defaults(Student $student): array
    {
        return [];
    }

    /** Turn validated input into the columns to save. */
    protected function attributesFor(Student $student, ?Model $record, array $data, Request $request): array
    {
        return $data;
    }

    /** Raw-input clean-up before validation (e.g. strip spaces from a phone number). */
    protected function prepare(Request $request): void {}

    /** Cross-field validation that a plain rule can not express. */
    protected function afterValidation(ValidatorInstance $validator, Request $request, Student $student, ?Model $record): void {}

    /** Called after a record is saved (move an uploaded file, reset a notification flag ...). */
    protected function saved(Model $record, ?array $original, Request $request): void {}

    // ------------------------------------------------------------------ list

    /** Newest first by the record's own date, unless a controller orders differently. */
    protected function ordered(Builder $query): Builder
    {
        $model = $this->model();
        $table = (new $model)->getTable();

        return $query->orderByDesc($table.'.'.$this->dateColumn())->orderByDesc($table.'.id');
    }

    /** The list's query without the Active | Trash tab, pagination or ordering: shared by index() and export(). */
    protected function filtered(Request $request): Builder
    {
        $model = $this->model();
        $table = (new $model)->getTable();

        $query = $this->restrict($model::query())->with($this->with());

        TableQuery::search($query, $request, $this->searchColumns());

        $query->when($request->integer('student_id'), fn ($q, $id) => $q->where($table.'.student_id', $id))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate($table.'.'.$this->dateColumn(), '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate($table.'.'.$this->dateColumn(), '<=', $d));

        if (static::YEAR && ($yearId = $this->academicYearFilter($request, false)['yearId'])) {
            $query->where($table.'.academic_year_id', $yearId);
        }

        $this->applyFilters($query, $request);

        return $query;
    }

    public function index(Request $request)
    {
        $items = $this->ordered($this->scopeTrash($this->filtered($request), $request))
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $years = static::YEAR ? $this->academicYearFilter($request, false) : null;

        return view('academiccore::students.care.lists.'.$this->key(), [
            'items' => $items,
            'key' => $this->key(),
            'kind' => $this->key(),
            'years' => $years['years'] ?? null,
            'yearId' => $years['yearId'] ?? null,
            'student' => $request->integer('student_id') ? Student::withTrashed()->find($request->integer('student_id')) : null,
        ] + $this->listData($request));
    }

    public function export(string $format, TableExporter $exporter, Request $request)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $rows = [];

        // The same query as the list (so the same filters AND the same confidential restriction), minus pagination.
        $this->ordered($this->filtered($request))
            ->chunk(500, function ($records) use (&$rows) {
                foreach ($records as $record) {
                    $rows[] = $this->exportRow($record);
                }
            });

        $title = __('p9.export_'.$this->key());

        return match ($format) {
            'csv' => $exporter->csv($title, $this->exportHeaders(), $rows),
            'excel' => $exporter->excel($title, $this->exportHeaders(), $rows),
            'pdf' => $exporter->pdf($title, $this->exportHeaders(), $rows),
        };
    }

    // --------------------------------------------------------- per student

    public function show(Student $student, $record)
    {
        $record = $this->find($student, $record);

        return view('academiccore::students.care.show', [
            'student' => $student,
            'record' => $record,
            'key' => $this->key(),
            'title' => $record->careLabel(),
            'details' => $this->detail($record),
            'canEdit' => CareAccess::can('edit', $this->key()),
            'back' => $this->returnTo(request(), $student),
        ]);
    }

    public function create(Request $request, Student $student)
    {
        $model = $this->model();
        $record = new $model($this->defaults($student));

        return $this->formView($request, $student, $record);
    }

    public function store(Request $request, Student $student): RedirectResponse
    {
        $this->prepare($request);
        $data = $this->validated($request, $student, null);

        $model = $this->model();
        /** @var Model&CareRecord $record */
        $record = new $model;
        $record->fill($this->attributesFor($student, null, $data, $request) + [
            'student_id' => $student->id,
            'recorded_by' => $request->user()?->id,
        ]);
        $record->save();
        $this->saved($record, null, $request);

        return redirect()->to($this->returnTo($request, $student))
            ->with('status', __('p9.saved', ['name' => $record->careLabel()]));
    }

    public function edit(Request $request, Student $student, $record)
    {
        return $this->formView($request, $student, $this->find($student, $record));
    }

    public function update(Request $request, Student $student, $record): RedirectResponse
    {
        $record = $this->find($student, $record);

        $this->prepare($request);
        $data = $this->validated($request, $student, $record);
        $original = $record->getOriginal();

        $record->fill($this->attributesFor($student, $record, $data, $request));
        $record->save();
        $record->logQuietUpdate();
        $this->saved($record, $original, $request);

        return redirect()->to($this->returnTo($request, $student))
            ->with('status', __('p9.updated', ['name' => $record->careLabel()]));
    }

    public function destroy(Request $request, Student $student, $record): RedirectResponse
    {
        $record = $this->find($student, $record);
        $record->delete();

        return redirect()->to($this->returnTo($request, $student))
            ->with('status', __('kit.trashed', ['name' => $this->trashName($record)]));
    }

    // --------------------------------------------------------------- helpers

    /** The live record of THIS student that the user may read; anything else is a 404. */
    protected function find(Student $student, $id): Model
    {
        return $this->restrict(($this->model())::query())
            ->where('student_id', $student->id)
            ->findOrFail($id);
    }

    protected function trashQuery(): Builder
    {
        return $this->restrict(($this->model())::query()->withTrashed());
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, Student $student, ?Model $record): array
    {
        $rules = $this->rules($request, $student, $record);

        $attributes = [];
        foreach (array_keys($rules) as $field) {
            $name = preg_replace('/\..*$/', '', $field);
            if (Lang::has('p9.f_'.$name)) {
                $attributes[$field] = __('p9.f_'.$name);
            }
        }

        $validator = Validator::make($request->all(), $rules, [], $attributes);
        $this->afterValidation($validator, $request, $student, $record);
        $validator->validate();

        return $validator->validated();
    }

    protected function formView(Request $request, Student $student, Model $record)
    {
        $key = $this->key();

        return view('academiccore::students.care.form', array_merge([
            'student' => $student,
            'record' => $record,
            'key' => $key,
            'title' => ($record->exists ? __('ui.edit') : __('ui.add')).' — '.__('p9.title_'.$key),
            'action' => $record->exists
                ? route('academic.students.care.'.$key.'.update', [$student, $record])
                : route('academic.students.care.'.$key.'.store', $student),
            'back' => $this->returnTo($request, $student),
            'fields' => 'academiccore::students.care.fields.'.$key,
            'files' => false,
        ], $this->formData($student, $record)));
    }

    /** A real date from ?from= / ?to=, else null. */
    protected function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }

    /** "after_or_equal:<date of birth>" when the student's birth date is known: nothing happens to a child before they are born. */
    protected function notBeforeBirth(Student $student): array
    {
        return $student->date_of_birth ? ['after_or_equal:'.$student->date_of_birth->toDateString()] : [];
    }

    protected function care(): StudentCareService
    {
        return app(StudentCareService::class);
    }
}
