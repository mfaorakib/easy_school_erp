<?php

namespace Modules\Timetable\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Modules\Timetable\Services\ProxyService;
use Modules\Timetable\Support\ProxyListFilter;

/**
 * Per teacher, for a month or a range: proxy periods GIVEN (classes they covered) against RECEIVED
 * (their own classes covered by someone else), a per-class split and a fairness hint (who is
 * covering the most). Printable, downloadable as PDF, exportable as CSV / Excel.
 */
class ProxyReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.view'),
        ];
    }

    public function __construct(private readonly ProxyService $proxies) {}

    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);
        $report = $this->proxies->report($from, $to, ! $request->boolean('all'));

        $per = TableQuery::perPage($request);
        $page = max(1, $request->integer('page', 1));
        $rows = new LengthAwarePaginator(
            $report['rows']->forPage($page, $per)->values(),
            $report['rows']->count(),
            $per,
            $page,
            ['path' => url()->current(), 'query' => $request->query()],
        );

        return view('timetable::proxy.report', [
            'rows' => $rows,
            'totals' => $report['totals'],
            'hint' => $report['hint'],
            'from' => $from,
            'to' => $to,
            'query' => $this->query($request, $from, $to),
        ]);
    }

    /** A print-ready page (the toolbar has Print and Download PDF); `?format=pdf` returns the PDF itself. */
    public function print(Request $request)
    {
        [$from, $to] = $this->range($request);
        $report = $this->proxies->report($from, $to, ! $request->boolean('all'));
        $query = $this->query($request, $from, $to);

        $view = view('timetable::proxy.report-print', [
            'title' => __('p6.proxy_report'),
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'hint' => $report['hint'],
            'from' => $from,
            'to' => $to,
            'pdfUrl' => route('timetable.proxy.report.print', $query + ['format' => 'pdf']),
        ]);

        if ($request->query('format') === 'pdf') {
            return BanglaPdf::stream($view->render(), 'proxy-report-'.$from->format('Ymd').'-'.$to->format('Ymd').'.pdf');
        }

        return $view;
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        [$from, $to] = $this->range($request);
        $report = $this->proxies->report($from, $to, ! $request->boolean('all'));

        $headers = [
            __('ui.teacher'), __('p6.given'), __('p6.taken'), __('p6.received'), __('p6.net'), __('p6.share'), __('p6.by_class'),
        ];

        $data = $report['rows']->map(fn ($r) => [
            $r['staff']->displayName(),
            $r['given'],
            $r['taken'],
            $r['received'],
            $r['net'],
            $r['share'].'%',
            collect($r['classes'])->map(fn ($c, $name) => $name.': '.$c['given'].'/'.$c['received'])->implode('; '),
        ])->all();

        $data[] = [__('ui.total'), $report['totals']['given'], $report['totals']['taken'], $report['totals']['received'], '', '', ''];

        return $exporter->{$format}(__('p6.proxy_report').' '.$from->format('Y-m-d').' – '.$to->format('Y-m-d'), $headers, $data);
    }

    /**
     * The report's date range: the month of today unless ?from / ?to say otherwise (swapped if
     * reversed, and never wider than a year so one request cannot pull the whole table).
     *
     * @return array{0:Carbon,1:Carbon}
     */
    private function range(Request $request): array
    {
        $from = $this->proxies->parseDate(ProxyListFilter::date($request->query('from')));
        $to = $this->proxies->parseDate(ProxyListFilter::date($request->query('to')));

        $from ??= ($to ?? now())->copy()->startOfMonth()->startOfDay();
        $to ??= $from->copy()->endOfMonth()->startOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 366) {
            $to = $from->copy()->addDays(366);
        }

        return [$from, $to];
    }

    /** What the print / export links carry. */
    private function query(Request $request, Carbon $from, Carbon $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()] + ($request->boolean('all') ? ['all' => 1] : []);
    }
}
