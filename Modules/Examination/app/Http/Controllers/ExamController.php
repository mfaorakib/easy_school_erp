<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamType;

class ExamController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index', 'show']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update']),
            new Middleware('permission:examination.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Exam::class;
    }

    public function index(Request $request)
    {
        $exams = $this->scopeTrash(Exam::query()->with('type')->withCount('schedules'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'type.name']))
            ->when($request->integer('exam_type_id'), fn ($q, $id) => $q->where('exam_type_id', $id))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('examination::exams.index', [
            'exams' => $exams,
            'types' => ExamType::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Exam $exam)
    {
        $exam->load('type')->loadCount('schedules');

        return view('examination::exams.show', compact('exam'));
    }

    public function create()
    {
        return view('examination::exams.form', ['exam' => new Exam, 'types' => ExamType::orderBy('name')->pluck('name', 'id')]);
    }

    public function store(Request $request)
    {
        Exam::create($this->validated($request));

        return redirect()->route('exam.exams.index')->with('status', 'Exam created.');
    }

    public function edit(Exam $exam)
    {
        return view('examination::exams.form', ['exam' => $exam, 'types' => ExamType::orderBy('name')->pluck('name', 'id')]);
    }

    public function update(Request $request, Exam $exam)
    {
        $exam->update($this->validated($request, $exam));

        return redirect()->route('exam.exams.index')->with('status', 'Exam updated.');
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return redirect()->route('exam.exams.index')->with('status', __('kit.trashed', ['name' => $exam->name]));
    }

    private function validated(Request $request, ?Exam $exam = null): array
    {
        $data = $request->validate([
            // Two exams of the same name in one session cannot be told apart in any
            // picker (results, seat plan, marks entry), so the second one is refused.
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('exams', 'name')
                    ->where('academic_year_id', Context::academicYearId())
                    ->whereNull('deleted_at')
                    ->ignore($exam?->id),
            ],
            'exam_type_id' => ['nullable', 'integer', Rule::exists('exam_types', 'id')->whereNull('deleted_at')],
            'is_active' => ['nullable', 'boolean'],
        ], ['name.unique' => __('a5.exam_exists')]);

        // A client that never sends the flag keeps the exam active on create and unchanged on update.
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($exam?->is_active ?? true);

        return $data;
    }
}
