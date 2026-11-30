<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Support\Context;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamType;

class ExamController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update']),
            new Middleware('permission:examination.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('examination::exams.index', ['exams' => Exam::with('type')->latest()->paginate(20)]);
    }

    public function create()
    {
        return view('examination::exams.form', ['exam' => new Exam, 'types' => ExamType::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        Exam::create($this->validated($request));

        return redirect()->route('exam.exams.index')->with('status', 'Exam created.');
    }

    public function edit(Exam $exam)
    {
        return view('examination::exams.form', ['exam' => $exam, 'types' => ExamType::orderBy('name')->get()]);
    }

    public function update(Request $request, Exam $exam)
    {
        $exam->update($this->validated($request, $exam));

        return redirect()->route('exam.exams.index')->with('status', 'Exam updated.');
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return redirect()->route('exam.exams.index')->with('status', 'Exam deleted.');
    }

    private function validated(Request $request, ?Exam $exam = null): array
    {
        return $request->validate([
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
        ]);
    }
}
