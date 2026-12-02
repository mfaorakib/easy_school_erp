<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Services\ClassTeacherService;
use Modules\Foundation\Support\GuardsRestore;
use Modules\HumanResource\Models\Staff;

class ClassTeacherController extends Controller implements HasMiddleware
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

    public function __construct(private readonly ClassTeacherService $service) {}

    protected function trashModel(): string
    {
        return ClassTeacherAssignment::class;
    }

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;

        $assignments = $this->scopeTrash(ClassTeacherAssignment::query()->with(['schoolClass', 'section', 'teachers.user']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['schoolClass.name', 'section.name', 'teachers.full_name']))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::class_teachers.index', [
            'assignments' => $assignments,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function show(ClassTeacherAssignment $classTeacher)
    {
        $classTeacher->load(['schoolClass', 'section', 'teachers.user']);

        return view('academiccore::class_teachers.show', ['assignment' => $classTeacher]);
    }

    public function create()
    {
        return view('academiccore::class_teachers.form', $this->formData() + ['assignment' => new ClassTeacherAssignment, 'selected' => []]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        try {
            $this->service->assign($data['class_id'], $data['section_id'], $data['teachers']);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['section_id' => $e->getMessage()]);
        }

        return redirect()->route('academic.class-teachers.index')->with('status', 'Class teacher assigned.');
    }

    public function edit(ClassTeacherAssignment $classTeacher)
    {
        return view('academiccore::class_teachers.form', $this->formData() + [
            'assignment' => $classTeacher,
            'selected' => $classTeacher->members()->pluck('teacher_id')->all(),
        ]);
    }

    public function update(Request $request, ClassTeacherAssignment $classTeacher)
    {
        $data = $this->validated($request);

        try {
            $this->service->update($classTeacher, $data['class_id'], $data['section_id'], $data['teachers']);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['section_id' => $e->getMessage()]);
        }

        return redirect()->route('academic.class-teachers.index')->with('status', 'Class teacher updated.');
    }

    public function destroy(ClassTeacherAssignment $classTeacher)
    {
        $this->service->delete($classTeacher);

        return redirect()->route('academic.class-teachers.index')->with('status', __('kit.trashed', ['name' => $this->trashName($classTeacher)]));
    }

    protected function trashName(Model $model): string
    {
        return trim(($model->schoolClass?->name ?? '#'.$model->class_id).' — '.($model->section?->name ?? '#'.$model->section_id));
    }

    /** Bringing a slot back must not give one class+section two teacher slots. */
    protected function restoreConflict(Model $model): ?string
    {
        return ClassTeacherAssignment::query()
            ->where('class_id', $model->class_id)->where('section_id', $model->section_id)
            ->whereKeyNot($model->id)->exists()
            ? __('a1.class_teacher_restore_clash')
            : null;
    }

    private function formData(): array
    {
        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'teachers' => Staff::teachers()->get()->mapWithKeys(fn ($t) => [$t->id => $t->full_name ?? $t->user?->name ?? '#'.$t->id])->all(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'teachers' => ['required', 'array', 'min:1', 'max:20'],
            'teachers.*' => ['integer', 'exists:staff,id'],
        ]);
    }
}
