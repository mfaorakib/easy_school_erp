<?php

namespace Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\Report;

class ExamReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reports.view'),
        ];
    }

    public function results(Request $request, ReportService $service)
    {
        [$examId, $classId, $sectionId] = $this->filters($request);

        $results = ($examId && $classId && $sectionId)
            ? $service->examResults($examId, $classId, $sectionId)
            : null;

        $rows = $results ? Report::search($results, $request, fn ($r) => optional($r->student)->full_name) : collect();

        return view('reports::exam_results', [
            'results' => $results,
            'rows' => Report::page($rows, $request),
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
        ] + $this->options());
    }

    public function merit(Request $request, ReportService $service)
    {
        [$examId, $classId, $sectionId] = $this->filters($request);
        $limit = min(max($request->integer('limit') ?: 10, 1), 1000);

        $results = ($examId && $classId && $sectionId)
            ? $service->meritList($examId, $classId, $sectionId, $limit)
            : null;

        return view('reports::merit_list', [
            'results' => $results,
            'rows' => Report::page($results ?? [], $request),
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'limit' => $limit,
        ] + $this->options());
    }

    public function exportResults(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$examId, $classId, $sectionId] = $this->filters($request);

        $results = ($examId && $classId && $sectionId) ? $service->examResults($examId, $classId, $sectionId) : collect();

        $headers = [__('ui.rank'), 'Student', 'Marks', __('ui.gpa'), __('ui.grade'), 'Result'];
        $rows = $results->map(fn ($r) => [
            $r->position,
            optional($r->student)->full_name ?? '—',
            $r->total_marks.' / '.$r->total_full_mark,
            $r->gpa,
            $r->grade ?: '—',
            $r->is_pass ? __('ui.pass') : __('ui.fail'),
        ])->all();

        return Report::export($format, $exporter, 'Exam Results', $headers, $rows);
    }

    public function exportMerit(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$examId, $classId, $sectionId] = $this->filters($request);
        $limit = min(max($request->integer('limit') ?: 10, 1), 1000);

        $results = ($examId && $classId && $sectionId) ? $service->meritList($examId, $classId, $sectionId, $limit) : collect();

        $headers = [__('ui.rank'), 'Student', 'Marks', __('ui.gpa'), __('ui.grade')];
        $rows = $results->map(fn ($r, $i) => [
            $r->position ?: $i + 1,
            optional($r->student)->full_name ?? '—',
            $r->total_marks.' / '.$r->total_full_mark,
            $r->gpa,
            $r->grade ?: '—',
        ])->all();

        return Report::export($format, $exporter, 'Merit List', $headers, $rows);
    }

    /** @return array{0:?int,1:?int,2:?int} */
    private function filters(Request $request): array
    {
        return [
            $request->integer('exam_id') ?: null,
            $request->integer('class_id') ?: null,
            $request->integer('section_id') ?: null,
        ];
    }

    private function options(): array
    {
        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'exams' => Exam::with('type')->latest()->get()
                ->mapWithKeys(fn ($e) => [$e->id => $e->name.(optional($e->type)->name ? ' — '.optional($e->type)->name : '')]),
        ];
    }
}
