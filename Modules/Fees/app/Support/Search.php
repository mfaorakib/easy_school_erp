<?php

namespace Modules\Fees\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Same contract as App\Core\Support\TableQuery::search() (case-insensitive LIKE over
 * columns, ?q=), but a column may sit behind a NESTED relation —
 * "assignment.student.full_name" — which the shared helper (one level only) cannot do.
 */
final class Search
{
    /** @param list<string> $columns */
    public static function apply(Builder $query, Request $request, array $columns, string $param = 'q'): Builder
    {
        $term = trim((string) $request->query($param, ''));
        if ($term === '' || $columns === []) {
            return $query;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $col) {
                if (str_contains($col, '.')) {
                    $pos = strrpos($col, '.');
                    $relation = substr($col, 0, $pos);
                    $field = substr($col, $pos + 1);
                    $q->orWhereHas($relation, fn ($r) => $r->where($field, 'like', $like));
                } else {
                    $q->orWhere($col, 'like', $like);
                }
            }
        });
    }
}
