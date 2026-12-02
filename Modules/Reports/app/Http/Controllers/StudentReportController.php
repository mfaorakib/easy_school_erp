<?php

namespace Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\Report;

class StudentReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reports.view'),
        ];
    }

    public function students(Request $request, ReportService $service)
    {
        [$classId, $sectionId] = $this->filters($request);

        $all = $service->studentList($classId, $sectionId);
        $rows = Report::search($all, $request, fn ($r) => $r['student']->full_name.' '.$r['student']->admission_no);

        return view('reports::students', [
            'rows' => Report::page($rows, $request),
            'classId' => $classId,
            'sectionId' => $sectionId,
        ] + $this->options());
    }

    public function guardians(Request $request, ReportService $service)
    {
        [$classId, $sectionId] = $this->filters($request);

        $all = $service->guardianList($classId, $sectionId);
        $rows = Report::search($all, $request, fn ($r) => $r['student']->full_name.' '.optional($r['guardian'])->guardian_name.' '.optional($r['guardian'])->father_name);

        return view('reports::guardians', [
            'rows' => Report::page($rows, $request),
            'classId' => $classId,
            'sectionId' => $sectionId,
        ] + $this->options());
    }

    public function exportStudents(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$classId, $sectionId] = $this->filters($request);

        $headers = ['Roll', __('ui.name'), 'Admission No', 'Class', 'Section', __('ui.mobile')];
        $rows = $service->studentList($classId, $sectionId)->map(fn ($r) => [
            $r['record']->roll_no,
            $r['student']->full_name,
            $r['student']->admission_no,
            optional($r['record']->schoolClass)->name,
            optional($r['record']->section)->name,
            $r['student']->mobile ?: '—',
        ])->all();

        return Report::export($format, $exporter, 'Student List', $headers, $rows);
    }

    public function exportGuardians(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$classId, $sectionId] = $this->filters($request);

        $headers = [__('ui.name'), __('ui.guardian'), 'Relation', __('ui.mobile'), 'Email'];
        $rows = $service->guardianList($classId, $sectionId)->map(fn ($r) => [
            $r['student']->full_name,
            optional($r['guardian'])->guardian_name ?: optional($r['guardian'])->father_name ?: '—',
            optional($r['guardian'])->guardian_relation ?: '—',
            optional($r['guardian'])->guardian_mobile ?: optional($r['guardian'])->father_mobile ?: '—',
            optional($r['guardian'])->guardian_email ?: '—',
        ])->all();

        return Report::export($format, $exporter, 'Guardian Contacts', $headers, $rows);
    }

    /** @return array{0:?int,1:?int} */
    private function filters(Request $request): array
    {
        return [$request->integer('class_id') ?: null, $request->integer('section_id') ?: null];
    }

    private function options(): array
    {
        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
