<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Services\StipendService;
use Modules\Fees\Support\Search;

/**
 * "Who received how much, from which programme, when" — the disbursement report
 * a funder (the education ministry, a trust) asks the school for.
 *
 * Exports reuse the shared TableExporter, whose CSV carries a UTF-8 BOM so a
 * Bengali student name opens correctly in Excel rather than as mojibake, and whose
 * PDF is rendered through mPDF so Bengali text is real text.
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
        $query = $this->service->reportQuery($filters);

        // Totals cover the WHOLE filtered report; only the table is paged.
        $total = round((float) (clone $query)->reorder()->sum('amount'), 2);
        $count = (clone $query)->reorder()->count();
        $students = StipendAward::allYears()->withTrashed()
            ->whereIn('id', (clone $query)->reorder()->select('stipend_award_id'))
            ->distinct()->count('student_id');

        $rows = $query
            ->tap(fn ($q) => Search::apply($q, $request, ['reference', 'period', 'award.student.full_name', 'award.student.admission_no']))
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::stipends.report', [
            'rows' => $rows,
            'total' => $total,
            'count' => $count,
            'students' => $students,
            'programs' => StipendProgram::orderBy('name')->pluck('name', 'id'),
            'sources' => StipendProgram::SOURCES,
            'filters' => $filters,
        ]);
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        // `excel` is the shared HTML-table .xls: still served for old links, but the screen offers CSV and PDF.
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
            'source' => in_array($request->query('source'), StipendProgram::SOURCES, true) ? $request->query('source') : null,
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
        ];
    }

    /** A malformed date filter used to reach the query as-is; ignore it instead. */
    private function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
