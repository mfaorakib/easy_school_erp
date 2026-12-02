<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\ClassService;
use Modules\Foundation\Support\GuardsRestore;
use Modules\Foundation\Support\ReferenceGuard;

class ClassController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index', 'show']),
            new Middleware('permission:academic.create', only: ['create', 'store']),
            new Middleware('permission:academic.edit', only: ['edit', 'update']),
            new Middleware('permission:academic.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly ClassService $service) {}

    protected function trashModel(): string
    {
        return SchoolClass::class;
    }

    public function index(Request $request)
    {
        $classes = $this->scopeTrash(SchoolClass::query()->with('sections'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('position')
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::classes.index', compact('classes'));
    }

    public function show(SchoolClass $class)
    {
        $class->load('sections');

        return view('academiccore::classes.show', [
            'class' => $class,
            'students' => StudentRecord::live()->where('class_id', $class->id)->count(),
        ]);
    }

    public function create()
    {
        return view('academiccore::classes.form', [
            'class' => new SchoolClass,
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'selected' => [],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->service->create($data, $request->input('sections', []));

        return redirect()->route('academic.classes.index')->with('status', 'Class created.');
    }

    public function edit(SchoolClass $class)
    {
        return view('academiccore::classes.form', [
            'class' => $class,
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'selected' => $class->classSections()->pluck('section_id')->all(),
        ]);
    }

    public function update(Request $request, SchoolClass $class)
    {
        $data = $this->validated($request, $class);
        $this->service->update($class, $data, $request->input('sections', []));

        return redirect()->route('academic.classes.index')->with('status', 'Class updated.');
    }

    public function destroy(SchoolClass $class)
    {
        try {
            $this->service->delete($class);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('academic.classes.index')->with('status', __('kit.trashed', ['name' => $class->name]));
    }

    /** A bulk delete keeps the same "class is in use" rule as a single delete. */
    protected function bulkDelete(Model $model): void
    {
        try {
            $this->service->delete($model);
        } catch (\RuntimeException $e) {
            $this->refuse($e->getMessage());
        }
    }

    protected function beforeForceDelete(Model $model): void
    {
        // The database cascades from a class into enrolments and subject assignments.
        if ($this->service->isInUse($model) || ReferenceGuard::isReferenced('class_id', $model->id, ['class_sections'])) {
            $this->refuse('class in use');
        }
    }

    protected function restoreConflict(Model $model): ?string
    {
        return SchoolClass::query()->where('name', $model->name)->whereKeyNot($model->id)->exists()
            ? __('a1.restore_name_taken', ['name' => $model->name])
            : null;
    }

    /** `$class` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?SchoolClass $class = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                new UniqueScoped(SchoolClass::class, 'name', $class?->id, __('a1.class_name_taken'))],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'position' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sections' => ['array'],
            'sections.*' => ['integer', 'exists:sections,id'],
        ]);
    }
}
