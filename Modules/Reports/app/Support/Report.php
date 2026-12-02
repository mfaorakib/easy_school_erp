<?php

namespace Modules\Reports\Support;

use App\Core\Support\TableQuery;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Small helpers every report controller shares: safe date filters, paging an in-memory result, and exports. */
final class Report
{
    /**
     * A YYYY-MM-DD filter from the query string. Anything else (a typo'd or hand-edited
     * URL) falls back to the default instead of reaching the query as garbage.
     */
    public static function date(Request $request, string $key, string $default): string
    {
        $value = trim((string) $request->query($key, ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : $default;
    }

    /** @return array{0:string,1:string} from/to, swapped if they came in the wrong order */
    public static function range(Request $request): array
    {
        $from = self::date($request, 'from', now()->startOfMonth()->toDateString());
        $to = self::date($request, 'to', now()->toDateString());

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /**
     * Pages a result that is computed in memory (a balance per student, an attendance tally)
     * so the table is paginated like every other list. Totals are computed by the caller
     * from the WHOLE set before this is called.
     */
    public static function page(iterable $items, Request $request, int $default = 20): LengthAwarePaginator
    {
        $items = Collection::make($items)->values();
        $per = TableQuery::perPage($request, $default);
        $page = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator(
            $items->forPage($page, $per)->values(),
            $items->count(),
            $per,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    /** Case-insensitive "contains" over a few text fields of an in-memory row set (the ?q= box). */
    public static function search(Collection $rows, Request $request, callable $haystack): Collection
    {
        $term = mb_strtolower(trim((string) $request->query('q', '')));

        return $term === ''
            ? $rows
            : $rows->filter(fn ($row) => str_contains(mb_strtolower((string) $haystack($row)), $term))->values();
    }

    /**
     * The download: a real CSV (UTF-8 with a BOM so Excel reads Bengali correctly) or a PDF
     * rendered through mPDF. `excel` is the legacy HTML-table .xls — still answered so old
     * links work, but the screens no longer offer it.
     */
    public static function export(string $format, TableExporter $exporter, string $title, array $headers, array $rows)
    {
        return match ($format) {
            'csv' => $exporter->csv($title, $headers, $rows),
            'pdf' => $exporter->pdf($title, $headers, $rows),
            'excel' => $exporter->excel($title, $headers, $rows),
            default => abort(404),
        };
    }
}
