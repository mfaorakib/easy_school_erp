<?php

namespace Modules\Lesson\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\HumanResource\Models\Staff;
use Modules\Lesson\Models\Lesson;

class LessonController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:lesson.view', only: ['index', 'show']),
            new Middleware('permission:lesson.create', only: ['create', 'store']),
            new Middleware('permission:lesson.edit', only: ['edit', 'update']),
            new Middleware('permission:lesson.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Lesson::class;
    }

    public function index(Request $request)
    {
        $lessons = $this->scopeTrash(
            Lesson::query()->with(['schoolClass', 'section', 'subject'])
                ->withCount(['topics', 'topics as completed_count' => fn ($q) => $q->where('is_complete', true)]),
            $request
        )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'subject.name', 'schoolClass.name']))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->when($request->integer('section_id'), fn ($q, $id) => $q->where('section_id', $id))
            ->when($request->integer('subject_id'), fn ($q, $id) => $q->where('subject_id', $id))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('lesson::lessons.index', [
            'lessons' => $lessons,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Lesson $lesson)
    {
        $lesson->load(['schoolClass', 'section', 'subject', 'teacher'])
            ->loadCount(['topics', 'topics as completed_count' => fn ($q) => $q->where('is_complete', true)]);

        return view('lesson::lessons.show', compact('lesson'));
    }

    public function create()
    {
        return view('lesson::lessons.form', $this->formData(new Lesson));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();

        Lesson::create($data);

        return redirect()->route('lesson.lessons.index')->with('status', 'Lesson created.');
    }

    public function edit(Lesson $lesson)
    {
        return view('lesson::lessons.form', $this->formData($lesson));
    }

    public function update(Request $request, Lesson $lesson)
    {
        $lesson->update($this->validated($request, $lesson));

        return redirect()->route('lesson.lessons.index')->with('status', 'Lesson updated.');
    }

    public function destroy(Lesson $lesson)
    {
        $lesson->delete();

        return redirect()->route('lesson.lessons.index')->with('status', __('kit.trashed', ['name' => $lesson->title]));
    }

    private function formData(Lesson $lesson): array
    {
        $teachers = Staff::teachers()->get();

        // Which (class, section, subject) each teacher is assigned to teach, so the form can
        // offer a teacher only for the subject chosen (the server enforces the same rule).
        $taught = SubjectAssignment::where('is_active', true)->whereNotNull('teacher_id')
            ->get(['teacher_id', 'class_id', 'section_id', 'subject_id'])
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->map(fn ($a) => "{$a->class_id}-{$a->section_id}-{$a->subject_id}")->unique()->values()->all());

        return [
            'lesson' => $lesson,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
            'teachers' => $teachers->mapWithKeys(fn ($t) => [$t->id => $t->full_name ?: optional($t->user)->name])->all(),
            'taught' => $taught->all(),
        ];
    }

    private function validated(Request $request, ?Lesson $lesson = null): array
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'teacher_id' => ['nullable', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            // A lesson date is a real calendar date near the school's own years: 1900 and
            // 9999-12-31 were both accepted before (and the portal then showed "31 Dec 9999").
            'lesson_date' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2101-01-01'],
        ]);

        // The same lesson twice for one class/section/subject/day is a double entry.
        $duplicate = Lesson::query()
            ->where('class_id', $data['class_id'])->where('section_id', $data['section_id'])
            ->where('subject_id', $data['subject_id'])->where('title', $data['title'])
            ->when($data['lesson_date'] ?? null, fn ($q, $d) => $q->whereDate('lesson_date', $d), fn ($q) => $q->whereNull('lesson_date'))
            ->when($lesson, fn ($q) => $q->whereKeyNot($lesson->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['title' => __('a5.lesson_duplicate')]);
        }

        // A teacher can only be named on a lesson for a subject they are assigned to teach in
        // that class and section.
        if (! empty($data['teacher_id'])) {
            $assigned = SubjectAssignment::where('teacher_id', $data['teacher_id'])
                ->where('class_id', $data['class_id'])->where('section_id', $data['section_id'])
                ->where('subject_id', $data['subject_id'])->where('is_active', true)->exists();

            if (! $assigned) {
                throw ValidationException::withMessages(['teacher_id' => __('a5.teacher_not_assigned')]);
            }
        }

        return $data;
    }
}
