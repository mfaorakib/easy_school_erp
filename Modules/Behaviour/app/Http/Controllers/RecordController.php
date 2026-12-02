<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\Student;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Behaviour\Services\BehaviourService;

class RecordController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index', 'show']),
            new Middleware('permission:behaviour.create', only: ['create', 'store']),
            new Middleware('permission:behaviour.edit', only: ['edit', 'update']),
            new Middleware('permission:behaviour.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly BehaviourService $service) {}

    protected function trashModel(): string
    {
        return BehaviourRecord::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->student?->full_name ?? '#'.$model->getKey()).' — '.($model->type?->title ?? '');
    }

    public function index(Request $request)
    {
        $records = $this->scopeTrash(
            BehaviourRecord::query()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'type']),
            $request
        )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'type.title', 'comment']))
            ->when($request->integer('student_id'), fn ($q, $id) => $q->where('student_id', $id))
            ->when($request->integer('behaviour_type_id'), fn ($q, $id) => $q->where('behaviour_type_id', $id))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate('incident_date', '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate('incident_date', '<=', $d))
            ->latest('incident_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('behaviour::records.index', [
            'records' => $records,
            'types' => BehaviourType::orderBy('title')->pluck('title', 'id'),
        ]);
    }

    public function show(BehaviourRecord $record)
    {
        $record->load(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'type', 'creator']);

        return view('behaviour::records.show', compact('record'));
    }

    public function create()
    {
        return view('behaviour::records.form', ['record' => new BehaviourRecord(['incident_date' => now()])] + $this->formData(null));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $this->service->record(
            (int) $data['student_id'],
            (int) $data['behaviour_type_id'],
            $data['incident_date'],
            $data['comment'] ?? null,
        );

        return redirect()->route('behaviour.records.index')->with('status', __('a8.behaviour_recorded'));
    }

    public function edit(BehaviourRecord $record)
    {
        $record->load('student');

        return view('behaviour::records.form', compact('record') + $this->formData($record));
    }

    public function update(Request $request, BehaviourRecord $record)
    {
        $data = $this->validated($request);

        $this->service->update($record, (int) $data['student_id'], (int) $data['behaviour_type_id'], $data['incident_date'], $data['comment'] ?? null);

        return redirect()->route('behaviour.records.index')->with('status', __('a8.behaviour_updated'));
    }

    public function destroy(BehaviourRecord $record)
    {
        $record->delete();

        return redirect()->route('behaviour.records.index')->with('status', __('kit.trashed', ['name' => $this->trashName($record)]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'behaviour_type_id' => ['required', Rule::exists('behaviour_types', 'id')->whereNull('deleted_at')],
            // A record of something that already happened — a future date is a typo.
            'incident_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** @return array<string, mixed> */
    private function formData(?BehaviourRecord $record): array
    {
        return [
            'hasStudents' => Student::where('is_active', true)->exists(),
            // A record being edited keeps its own type selectable even if that type was since switched off.
            'types' => BehaviourType::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $record?->behaviour_type_id))->orderBy('title')->get(),
        ];
    }

    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);

        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
