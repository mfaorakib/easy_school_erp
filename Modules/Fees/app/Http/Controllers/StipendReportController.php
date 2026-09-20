<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Services\StipendService;

/**
 * "Who received how much, from which programme, when" — the disbursement report
 * a funder (the education ministry, a trust) asks the school for.
 *
 * Exports reuse the shared TableExporter, whose CSV carries a UTF-8 BOM so a
 * Bengali student name opens correctly in Excel rather than as mojibake.
 */
class StipendReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.view'),
        ];
    }

    public function __construct(private readonly StipendService $service) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $report  = $this->service->report($filters);

        return view('fees::stipends.report', [
            'rows'     => $report['rows'],
            'total'    => $report['total'],
            'students' => $report['students'],
            'programs' => StipendProgram::orderBy('name')->get(),
            'sources'  => StipendProgram::SOURCES,
            'filters'  => $filters,
        ]);
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $report = $this->service->report($this->filters($request));

        $headers = ['Paid on', 'Student', 'Admission no', 'Programme', 'Source', 'Funder', 'Period', 'Amount', 'Method', 'Reference'];

        $rows = $report['rows']->map(fn ($d) => [
            $d->paid_on?->format('Y-m-d'),
            $d->award?->student?->full_name ?? '—',
            $d->award?->student?->admission_no ?? '—',
            $d->award?->program?->name ?? '—',
            $d->award?->program?->source ?? '—',
            $d->award?->program?->funder ?? '—',
            $d->period ?? '—',
            number_format((float) $d->amount, 2, '.', ''),
            $d->method,
            $d->reference ?? '—',
        ])->all();

        // A funder's report is checked against a total, so carry it in the file.
        $rows[] = ['', '', '', '', '', '', 'TOTAL', number_format($report['total'], 2, '.', ''), '', ''];

        return $exporter->{$format}('Stipend Disbursements', $headers, $rows);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'program_id' => $request->integer('program_id') ?: null,
            'student_id' => $request->integer('student_id') ?: null,
            'source'     => $request->get('source') ?: null,
            'from'       => $request->get('from') ?: null,
            'to'         => $request->get('to') ?: null,
        ];
    }
}
