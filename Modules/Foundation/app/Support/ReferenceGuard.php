<?php

namespace Modules\Foundation\Support;

use Illuminate\Support\Facades\DB;

/**
 * "Is anything still pointing at this record?" for a permanent delete.
 *
 * Most relations to a class, section, subject or student are ON DELETE CASCADE, so a
 * hard delete silently takes fee structures, marks, timetables and the like with it.
 * Instead of listing every dependent table by hand (and missing the next one a module
 * adds), this looks at every table that has the foreign-key column - soft-deleted rows
 * included, because the cascade removes those too.
 */
final class ReferenceGuard
{
    /** @var array<string,list<string>> column => tables that have it */
    private static array $tables = [];

    /**
     * @param  string  $column  e.g. "class_id"
     * @param  list<string>  $except  tables that belong to the record itself and may go with it
     * @return list<string> the tables still holding rows for $id (empty = safe to delete for good)
     */
    public static function holders(string $column, int|string $id, array $except = []): array
    {
        $found = [];

        foreach (self::tablesWith($column) as $table) {
            if (in_array($table, $except, true)) {
                continue;
            }

            if (DB::table($table)->where($column, $id)->exists()) {
                $found[] = $table;
            }
        }

        return $found;
    }

    public static function isReferenced(string $column, int|string $id, array $except = []): bool
    {
        return self::holders($column, $id, $except) !== [];
    }

    /** @return list<string> */
    private static function tablesWith(string $column): array
    {
        return self::$tables[$column] ??= DB::table('information_schema.columns as c')
            ->join('information_schema.tables as t', fn ($j) => $j->on('t.table_schema', '=', 'c.table_schema')->on('t.table_name', '=', 'c.table_name'))
            ->where('c.table_schema', DB::getDatabaseName())
            ->where('c.column_name', $column)
            ->where('t.table_type', 'BASE TABLE')
            ->selectRaw('c.table_name as tbl')
            ->pluck('tbl')
            ->map(fn ($t) => (string) $t)
            ->all();
    }
}
