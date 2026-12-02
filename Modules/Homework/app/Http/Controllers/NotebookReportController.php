<?php

namespace Modules\Homework\Http\Controllers;

use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\Foundation\Models\AcademicYear;
use Modules\Homework\Services\NotebookCheckService;

/**
 * Notebook coverage report for the head teacher: per teacher how much was checked, and per
 * class / section / subject when it was last checked - with the ones that have gone unchecked
 * for more than N days (default 14) flagged, so gaps are visible at a glance.
 *
 * A subject teacher sees only their own figures; admin-level users see everyone's.
 */
class NotebookReportController extends Controller implements HasMiddleware
{
    public const VIEWS = ['gaps', 'teachers'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:homework.view'),
        ];
    }

    public function __construct(private readonly NotebookCheckService $service) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $scoped = ! $this->service->seesAll($user);
        [$filters, $days] = $this->filters($request);

        $coverage = $this->coverage($filters, $days);
        $view = $this->view($request);

        $rows = $view === 'teachers' ? $coverage['teachers'] : $this->onlyGaps($coverage['gaps'], $request);

        return view('homework::notebook.report', [
            'coverage' => $coverage,
            'tab' => $view,
            'rows' => $this->page($rows, $request),
            'filters' => $filters,
            'days' => $days,
            'onlyGaps' => $request->boolean('only_gaps'),
            'scoped' => $scoped,
            'teachers' => $scoped ? [] : $this->service->staffOptions(),
            'classes' => SchoolClass::active()->orderBy('position')->orderBy('name')->pluck('name', 'id'),
            'exportParams' => array_filter(['view' => $view, 'days' => $days, 'class_id' => $filters['class_id'], 'staff_id' => $scoped ? null : $filters['staff_id'], 'from' => $filters['from'], 'to' => $filters['to'], 'only_gaps' => $request->boolean('only_gaps') ? 1 : null], fn ($v) => $v !== null && $v !== ''),
        ]);
    }

    /** A printable report: HTML to print from the browser, or (?pdf=1) a real PDF through mPDF. */
    public function print(Request $request)
    {
        [$filters, $days] = $this->filters($request);

        $html = view('homework::notebook.report-print', [
            'coverage' => $this->coverage($filters, $days),
            'filters' => $filters,
            'days' => $days,
            'pdf' => $request->boolean('pdf'),
            'school' => config('app.name'),
            'year' => AcademicYear::find(Context::academicYearId())?->title,
            'classFilter' => $filters['class_id'] ? SchoolClass::find($filters['class_id'])?->name : null,
        ])->render();

        if ($request->boolean('pdf')) {
            return BanglaPdf::stream($html, 'notebook-coverage.pdf', 'A4', 'L');
        }

        return response($html);
    }

    /** CSV / Excel / PDF of the table the screen is showing (all of its rows, not just the page). */
    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        [$filters, $days] = $this->filters($request);
        $coverage = $this->coverage($filters, $days);

        if ($this->view($request) === 'teachers') {
            $title = __('p7.report_by_teacher');
            $headers = [__('ui.teacher'), __('p7.checks'), __('p7.students_checked'), __('p7.classes_covered'), __('p7.what_checked'), __('p7.last_checked'), __('p7.days_since')];
            $rows = collect($coverage['teachers'])->map(fn ($t) => [
                $t['name'], $t['checks'], $t['students_checked'], $t['class_count'],
                implode('; ', $t['targets']), $t['last_check_date'], $t['days_since'],
            ])->all();
        } else {
            $title = __('p7.report_gaps', ['days' => $days]);
            $headers = [__('ui.class'), __('ui.section'), __('ui.subject'), __('ui.teacher'), __('p7.checks'), __('p7.last_checked'), __('p7.days_since'), __('ui.status')];
            $rows = collect($this->onlyGaps($coverage['gaps'], $request))->map(fn ($g) => [
                $g['class'], $g['section'], $g['subject'], implode(', ', $g['teachers']), $g['checks'],
                $g['last_check_date'], $g['days_since'], __('p7.gap_'.$g['status'], ['days' => $days]),
            ])->all();
        }

        return match ($format) {
            'csv' => $exporter->csv($title, $headers, $rows),
            'excel' => $exporter->excel($title, $headers, $rows),
            'pdf' => $exporter->pdf($title, $headers, $rows),
        };
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{teachers:list<array>, gaps:list<array>, summary:array<string,int>, days:int} */
    private function coverage(array $filters, int $days): array
    {
        $user = auth()->user();

        // A teacher who has no staff row has nothing of their own to report - never fall back to everyone's.
        if (! $this->service->seesAll($user) && ! $this->service->staffIdOf($user)) {
            return ['teachers' => [], 'gaps' => [], 'days' => $days, 'summary' => ['checks' => 0, 'teachers' => 0, 'tracked' => 0, 'never' => 0, 'stale' => 0, 'ok' => 0]];
        }

        return $this->service->coverage($filters, $days);
    }

    /** @return array{0:array{staff_id:?int,class_id:?int,from:?string,to:?string},1:int} */
    private function filters(Request $request): array
    {
        $user = $request->user();
        $scoped = ! $this->service->seesAll($user);
        $year = AcademicYear::find(Context::academicYearId());

        $from = $this->date($request, 'from') ?? $year?->start_date?->toDateString();
        $to = $this->date($request, 'to') ?? now()->toDateString();
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [[
            // A subject teacher is always pinned to their own staff id, whatever the query string says.
            'staff_id' => $scoped ? $this->service->staffIdOf($user) : ($request->integer('staff_id') ?: null),
            'class_id' => $request->integer('class_id') ?: null,
            'from' => $from,
            'to' => $to,
        ], max(1, min(365, $request->integer('days') ?: 14))];
    }

    private function view(Request $request): string
    {
        return in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'gaps';
    }

    /** @param  list<array<string,mixed>>  $gaps */
    private function onlyGaps(array $gaps, Request $request): array
    {
        return $request->boolean('only_gaps')
            ? array_values(array_filter($gaps, fn ($g) => $g['status'] !== 'ok'))
            : $gaps;
    }

    /** Pages an in-memory result like every other list (the figures above are computed from the whole set). */
    private function page(array $rows, Request $request): LengthAwarePaginator
    {
        $per = TableQuery::perPage($request);
        $last = max(1, (int) ceil(count($rows) / $per));
        $page = min(max(1, (int) $request->query('page', 1)), $last);

        return (new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $per, $per),
            count($rows),
            $per,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        ))->withQueryString();
    }

    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
