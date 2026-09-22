<?php

namespace Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Foundation\Models\AcademicYear;
use Modules\Reports\Services\ReportService;

class FeeReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reports.view'),
        ];
    }

    public function collection(Request $request, ReportService $service)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $classId = $request->integer('class_id') ?: null;

        $data = $service->feesCollection($from, $to, $classId);

        $classes = SchoolClass::active()->orderBy('name')->get();

        return view('reports::fees_collection', compact('data', 'from', 'to', 'classId', 'classes'));
    }

    /**
     * Outstanding dues. Defaults to the live roster's current debt; choosing a
     * past session answers "what is that session still owed", which survives
     * the students having been promoted out of it since.
     */
    public function due(Request $request, ReportService $service)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $years = AcademicYear::orderByDesc('start_date')->get();
        // Absent means the live roster (no year filter), which is the default view.
        $yearId = $request->filled('academic_year_id')
            ? ((int) $request->input('academic_year_id') ?: null)
            : null;
        $year = $years->firstWhere('id', $yearId);

        $data = $service->feesDue($classId, $sectionId, $year?->id);

        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();

        return view('reports::fees_due', compact('data', 'classId', 'sectionId', 'classes', 'sections', 'years', 'year')
            + ['yearId' => $year?->id]);
    }

    /** Same filters as collection(), formatted for download instead of an HTML table. */
    public function exportCollection(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $classId = $request->integer('class_id') ?: null;

        $data = $service->feesCollection($from, $to, $classId);

        $headers = ['Date', 'Student', 'Fee Type', 'Amount', 'Fine', 'Discount', 'Method', 'Received By'];
        $rows = collect($data['payments'])->map(fn ($p) => [
            $p->paid_on?->format('d M Y'),
            optional(optional($p->assignment)->student)->full_name,
            optional(optional(optional($p->assignment)->master)->type)->name,
            number_format($p->amount, 2),
            number_format($p->fine, 2),
            number_format($p->discount, 2),
            $p->method,
            optional($p->receiver)->name,
        ])->all();

        return match ($format) {
            'csv' => $exporter->csv('Fees Collection', $headers, $rows),
            'excel' => $exporter->excel('Fees Collection', $headers, $rows),
            'pdf' => $exporter->pdf('Fees Collection', $headers, $rows),
            default => abort(404),
        };
    }

    /** Same filters as due(), formatted for download instead of an HTML table. */
    public function exportDue(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        // Same session filter as due(), so the download matches the screen.
        $yearId = $request->filled('academic_year_id')
            ? ((int) $request->input('academic_year_id') ?: null)
            : null;

        $data = $service->feesDue($classId, $sectionId, $yearId);

        $headers = ['Roll', 'Student', 'Admission No', 'Net', 'Paid/Settled', 'Due'];
        $rows = collect($data['rows'])->map(fn ($r) => [
            $r['roll_no'],
            $r['student']->full_name,
            $r['student']->admission_no,
            number_format($r['net'], 2),
            number_format($r['settled'], 2),
            number_format($r['due'], 2),
        ])->all();

        return match ($format) {
            'csv' => $exporter->csv('Fees Due', $headers, $rows),
            'excel' => $exporter->excel('Fees Due', $headers, $rows),
            'pdf' => $exporter->pdf('Fees Due', $headers, $rows),
            default => abort(404),
        };
    }
}
