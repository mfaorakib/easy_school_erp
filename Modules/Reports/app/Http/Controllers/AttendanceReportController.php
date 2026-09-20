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

class AttendanceReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reports.view'),
        ];
    }

    public function index(Request $request, ReportService $service)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());

        $summary = ($classId && $sectionId)
            ? $service->attendanceSummary($classId, $sectionId, $from, $to)
            : null;

        return view('reports::attendance', compact('summary', 'classId', 'sectionId', 'from', 'to') + [
            'classes'  => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
        ]);
    }

    /** Same filters as index(), formatted for download instead of an HTML table. Requires class+section, same as the on-screen report. */
    public function export(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());

        $summary = ($classId && $sectionId) ? $service->attendanceSummary($classId, $sectionId, $from, $to) : ['rows' => []];

        $headers = ['Roll', __('ui.name'), __('ui.present'), __('ui.late'), __('ui.absent'), __('ui.half_day'), __('ui.holiday'), __('ui.attendance_rate')];
        $rows = collect($summary['rows'])->map(fn ($r) => [
            $r['roll_no'],
            $r['student']->full_name,
            $r['present'],
            $r['late'],
            $r['absent'],
            $r['half'],
            $r['holiday'],
            $r['rate'].'%',
        ])->all();

        return match ($format) {
            'csv' => $exporter->csv('Attendance Summary', $headers, $rows),
            'excel' => $exporter->excel('Attendance Summary', $headers, $rows),
            'pdf' => $exporter->pdf('Attendance Summary', $headers, $rows),
            default => abort(404),
        };
    }
}
