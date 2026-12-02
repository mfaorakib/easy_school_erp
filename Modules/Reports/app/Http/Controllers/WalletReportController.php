<?php

namespace Modules\Reports\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\Report;

class WalletReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reports.view'),
        ];
    }

    public function index(Request $request, ReportService $service)
    {
        [$from, $to] = Report::range($request);

        $query = $service->walletQuery($from, $to);

        // Totals cover the WHOLE date range; only the table is paged.
        $totals = [
            'total_credit' => (float) (clone $query)->reorder()->where('type', 'credit')->sum('amount'),
            'total_debit' => (float) (clone $query)->reorder()->where('type', 'debit')->sum('amount'),
        ];

        $transactions = $query
            ->tap(fn ($q) => $request->filled('type') && in_array($request->query('type'), ['credit', 'debit'], true)
                ? $q->where('type', $request->query('type')) : $q)
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('reports::wallet', [
            'transactions' => $transactions,
            'data' => $totals,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function export(string $format, Request $request, ReportService $service, TableExporter $exporter)
    {
        [$from, $to] = Report::range($request);

        $headers = ['Date', 'User', 'Type', 'Amount', 'Balance After', 'Note'];
        $rows = $service->walletQuery($from, $to)->get()->map(fn ($t) => [
            $t->transacted_on?->format('d M Y'),
            optional(optional($t->wallet)->user)->name ?? '—',
            ucfirst($t->type),
            number_format($t->amount, 2),
            number_format($t->balance_after, 2),
            $t->note ?: '—',
        ])->all();

        return Report::export($format, $exporter, 'Wallet Report', $headers, $rows);
    }
}
