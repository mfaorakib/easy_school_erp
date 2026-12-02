<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\SubjectAssignmentService;
use Modules\Foundation\Support\GuardsRestore;
use Modules\HumanResource\Models\Staff;

class SubjectAssignmentController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index', 'show']),
            new Middleware('permission:academic.edit', only: ['store']),
            new Middleware('permission:academic.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly SubjectAssignmentService $service) {}

    protected function trashModel(): string
    {
        return SubjectAssignment::class;
    }

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // The tick-boxes / teacher / stream of the matrix start from what is already saved for the
        // chosen section - they used to open blank, so saving again wiped the section's subjects.
        $prefill = collect();
        if ($classId && $sectionId) {
            $prefill = SubjectAssignment::query()
                ->where('class_id', $classId)->where('section_id', $sectionId)
                ->get()->keyBy('subject_id');
        }

        $existing = $this->scopeTrash(SubjectAssignment::query()->with(['subject', 'teacher.user', 'section', 'schoolClass', 'studentGroup']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['subject.name', 'section.name', 'schoolClass.name']))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->orderBy('class_id')->orderBy('section_id')->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::subject_assignments.index', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'subjects' => Subject::active()->orderBy('name')->get(),
            'teachers' => Staff::teachers()->get()->mapWithKeys(fn ($t) => [$t->id => $t->full_name ?? $t->user?->name ?? '#'.$t->id])->all(),
            'groups' => StudentGroup::orderBy('name')->pluck('name', 'id')->all(),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'prefill' => $prefill,
            'existing' => $existing,
        ]);
    }

    public function show(SubjectAssignment $subjectAssignment)
    {
        $subjectAssignment->load(['subject', 'teacher.user', 'section', 'schoolClass', 'studentGroup']);

        return view('academiccore::subject_assignments.show', ['assignment' => $subjectAssignment]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            // Optional: with every box unticked the browser sends no `subjects` at
            // all, and that is how the last subject of a section gets removed.
            'subjects' => ['nullable', 'array', 'max:200'],
            'subjects.*' => ['integer', 'exists:subjects,id'],
            'teachers' => ['array'],
            'teachers.*' => ['nullable', 'integer', 'exists:staff,id'],
            'groups' => ['array'],
            'groups.*' => ['nullable', 'integer', 'exists:student_groups,id'],
        ]);

        $data['subjects'] ??= [];

        // "All sections" only ever appends to each section, so an empty tick-list
        // there would do nothing yet still report success. Clearing needs one
        // specific section.
        if ($data['subjects'] === [] && empty($data['section_id'])) {
            throw ValidationException::withMessages([
                'subjects' => 'Tick at least one subject, or pick a single section to clear its subjects.',
            ]);
        }

        $teachers = $request->input('teachers', []); // subject_id => teacher_id
        $groups = $request->input('groups', []);   // subject_id => student_group_id ("" = every student)
        $pairs = array_map(fn ($subjectId) => [
            'subject_id' => (int) $subjectId,
            'teacher_id' => ! empty($teachers[$subjectId]) ? (int) $teachers[$subjectId] : null,
            'student_group_id' => ! empty($groups[$subjectId]) ? (int) $groups[$subjectId] : null,
        ], $data['subjects']);

        $this->service->assign($data['class_id'], $data['section_id'] ?? null, $pairs, replace: true);

        return redirect()
            ->route('academic.subject-assignments.index', ['class_id' => $data['class_id'], 'section_id' => $data['section_id'] ?? null])
            ->with('status', $data['subjects'] === [] ? 'Subject assignments cleared.' : 'Subjects assigned.');
    }

    public function destroy(SubjectAssignment $subjectAssignment)
    {
        $subjectAssignment->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($subjectAssignment)]));
    }

    protected function trashName(Model $model): string
    {
        return trim(($model->subject?->name ?? '#'.$model->subject_id).' — '.($model->schoolClass?->name ?? '').' '.($model->section?->name ?? ''));
    }

    /** Restoring must not give a section the same subject twice. */
    protected function restoreConflict(Model $model): ?string
    {
        return SubjectAssignment::query()
            ->where('class_id', $model->class_id)->where('section_id', $model->section_id)->where('subject_id', $model->subject_id)
            ->whereKeyNot($model->id)->exists()
            ? __('a1.subject_assignment_restore_clash')
            : null;
    }
}
