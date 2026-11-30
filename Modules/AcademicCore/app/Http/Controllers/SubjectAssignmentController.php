<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Http\Controllers\Controller;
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
use Modules\HumanResource\Models\Staff;

class SubjectAssignmentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index']),
            new Middleware('permission:academic.edit', only: ['store']),
        ];
    }

    public function __construct(private readonly SubjectAssignmentService $service) {}

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $existing = collect();
        if ($classId) {
            $existing = SubjectAssignment::with(['subject', 'teacher', 'section', 'studentGroup'])
                ->where('class_id', $classId)
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->get();
        }

        return view('academiccore::subject_assignments.index', [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'subjects' => Subject::active()->orderBy('name')->get(),
            'teachers' => Staff::teachers()->get(),
            'groups' => StudentGroup::orderBy('name')->get(),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'existing' => $existing,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            // Optional: with every box unticked the browser sends no `subjects` at
            // all, and that is how the last subject of a section gets removed.
            'subjects' => ['nullable', 'array'],
            'subjects.*' => ['integer', 'exists:subjects,id'],
            'teachers' => ['array'],
            'groups' => ['array'],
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
}
