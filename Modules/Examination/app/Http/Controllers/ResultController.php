<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Services\ExamResultService;

class ResultController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.results.view', only: ['index']),
            new Middleware('permission:examination.results.publish', only: ['compute']),
        ];
    }

    public function __construct(private readonly ExamResultService $service) {}

    public function index(Request $request)
    {
        $examId = $request->integer('exam_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // Results are derived from marks (computed, not typed in), so the list is
        // paginated and searchable but has no per-row edit/delete: recompute instead.
        if ($examId && $classId && $sectionId) {
            $results = ExamResult::where('exam_id', $examId)->where('class_id', $classId)
                ->where('section_id', $sectionId)->with('student')
                ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'grade']))
                ->orderBy('position')->orderBy('id')
                ->paginate(TableQuery::perPage($request))
                ->withQueryString();
        } else {
            $results = new LengthAwarePaginator([], 0, TableQuery::perPage($request), 1, ['path' => $request->url()]);
        }

        return view('examination::results.index', [
            'exams' => Exam::active()->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'results' => $results,
        ]);
    }

    public function compute(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'force' => ['sometimes', 'boolean'],
        ]);

        if (! $request->boolean('force')) {
            $missing = $this->service->missingMarks($data['exam_id'], $data['class_id'], $data['section_id']);
            if ($missing->isNotEmpty()) {
                $summary = $missing->map(fn ($m) => $m['name'].' ('.$m['subjects']->implode(', ').')')->implode('; ');

                return redirect()->route('exam.results.index', $data)
                    ->with('error', "Marks are missing for {$missing->count()} student(s), which would be scored as absent: {$summary}. Enter the missing marks, or tick \"Compute anyway\" to proceed regardless.")
                    ->with('missing_marks', true);
            }
        }

        $n = $this->service->computeResults($data['exam_id'], $data['class_id'], $data['section_id']);

        return redirect()->route('exam.results.index', $data)
            ->with('status', "Results computed for {$n} students.");
    }
}
