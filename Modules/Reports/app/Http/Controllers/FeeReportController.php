<?php

namespace Modules\Reports\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Foundation\Models\AcademicYear;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\Report;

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
        [$from, $to] = Report::range($request);
        $classId = $request->integer('class_id') ?: null;

        $query = $service->feesCollectionQuery($from, $to, $classId)
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->query('method')));

        // Totals cover the whole range and class; only the table is paged.
        $sums = (clone $query)->reorder()->selectRaw('COALESCE(SUM(amount),0) as a, COALESCE(SUM(fine),0) as f, COALESCE(SUM(discount),0) as d')->toBase()->first();
        $data = [
            'total_amount' => (float) ($sums->a ?? 0),
            'total_fine' => (float) ($sums->f ?? 0),
            'total_discount' => (float) ($sums->d ?? 0),
        ];

        $payments = $query
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('reports::fees_collection', [
            'payments' => $payments,
            'data' => $data,
            'from' => $from,
            'to' => $to,
            'classId' => $classId,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'methods' => \Modules\Fees\Models\FeePayment::query()->select('method')->distinct()->orderBy('method')->pluck('method', 'method'),
        ]);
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
        $rows = Report::search(collect($data['rows']), $request, fn ($r) => $r['student']->full_name.' '.$r['student']->admission_no);

        return view('reports::fees_due', [
            'data' => $data,
            'rows' => Report::page($rows, $request),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'years' => $years->mapWithKeys(fn ($ay) => [$ay->id => $ay->title.($ay->is_active ? ' — '.__('ui.active') : '')]),
            'year' => $year,
            'yearId' => $year?->id,
        ]);
    }

    /** Same filters as collection(), formatted for download instead of an HTML table. */
    public function exportCollection(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$from, $to] = Report::range($request);
        $classId = $request->integer('class_id') ?: null;

        $payments = $service->feesCollectionQuery($from, $to, $classId)
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->query('method')))
            ->get();

        $headers = ['Date', 'Student', 'Fee Type', 'Amount', 'Fine', 'Discount', 'Method', 'Received By'];
        $rows = $payments->map(fn ($p) => [
            $p->paid_on?->format('d M Y'),
            optional(optional($p->assignment)->student)->full_name,
            optional(optional(optional($p->assignment)->master)->type)->name,
            number_format($p->amount, 2),
            number_format($p->fine, 2),
            number_format($p->discount, 2),
            $p->method,
            optional($p->receiver)->name,
        ])->all();

        return Report::export($format, $exporter, 'Fees Collection', $headers, $rows);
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

        return Report::export($format, $exporter, 'Fees Due', $headers, $rows);
    }
}
