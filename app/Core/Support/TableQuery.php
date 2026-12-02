<?php

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Small helpers every list page's controller shares so that paging and
 * searching behave identically everywhere.
 *
 *     $items = Foo::query()
 *         ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code', 'student.name']))
 *         ->latest()
 *         ->paginate(TableQuery::perPage($request))
 *         ->withQueryString();
 */
final class TableQuery
{
    public const SIZES = [10, 20, 50, 100];

    /** Rows per page from ?per_page= — only a known size is honoured. */
    public static function perPage(Request $request, int $default = 20): int
    {
        $n = (int) $request->query('per_page', $default);

        return in_array($n, self::SIZES, true) ? $n : $default;
    }

    /**
     * Case-insensitive LIKE search over columns and relation columns
     * ("relation.column"). Does nothing when ?q= is empty.
     *
     * @param  list<string>  $columns
     */
    public static function search(Builder $query, Request $request, array $columns, string $param = 'q'): Builder
    {
        $raw = $request->query($param, '');
        // A hand-edited ?q[]=x is an array: treat anything that is not a plain string as "no search".
        $term = is_string($raw) ? trim($raw) : '';
        if ($term === '' || $columns === []) {
            return $query;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $col) {
                if (str_contains($col, '.')) {
                    [$relation, $field] = explode('.', $col, 2);
                    $q->orWhereHas($relation, fn ($r) => $r->where($field, 'like', $like));
                } else {
                    $q->orWhere($col, 'like', $like);
                }
            }
        });
    }
}
