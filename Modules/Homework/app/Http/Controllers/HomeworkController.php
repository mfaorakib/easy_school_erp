<?php

namespace Modules\Homework\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\Homework\Models\Homework;
use Modules\HumanResource\Models\Staff;

class HomeworkController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:homework.view', only: ['index', 'show']),
            new Middleware('permission:homework.create', only: ['create', 'store']),
            new Middleware('permission:homework.edit', only: ['edit', 'update']),
            new Middleware('permission:homework.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Homework::class;
    }

    public function index(Request $request)
    {
        $homeworks = $this->scopeTrash(Homework::query()->with(['schoolClass', 'section', 'subject']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'subject.name', 'schoolClass.name']))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->when($request->integer('section_id'), fn ($q, $id) => $q->where('section_id', $id))
            ->when($request->integer('subject_id'), fn ($q, $id) => $q->where('subject_id', $id))
            ->latest('homework_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('homework::homeworks.index', [
            'homeworks' => $homeworks,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Homework $homework)
    {
        $homework->load(['schoolClass', 'section', 'subject', 'teacher'])
            ->loadCount(['students', 'students as completed_count' => fn ($q) => $q->where('is_complete', true)]);

        return view('homework::homeworks.show', compact('homework'));
    }

    public function create()
    {
        return view('homework::homeworks.form', $this->formData(new Homework));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();

        Homework::create($data);

        return redirect()->route('homework.homeworks.index')->with('status', 'Homework created.');
    }

    public function edit(Homework $homework)
    {
        return view('homework::homeworks.form', $this->formData($homework));
    }

    public function update(Request $request, Homework $homework)
    {
        $homework->update($this->validated($request));

        return redirect()->route('homework.homeworks.index')->with('status', 'Homework updated.');
    }

    public function destroy(Homework $homework)
    {
        $homework->delete();

        return redirect()->route('homework.homeworks.index')->with('status', __('kit.trashed', ['name' => $homework->title]));
    }

    private function formData(Homework $homework): array
    {
        return [
            'homework' => $homework,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
            'teachers' => Staff::teachers()->get()->mapWithKeys(fn ($t) => [$t->id => $t->full_name ?: optional($t->user)->name])->all(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'teacher_id' => ['nullable', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'homework_date' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2101-01-01'],
            'submission_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:homework_date', 'before:2101-01-01'],
            'evaluation_marks' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
    }
}
