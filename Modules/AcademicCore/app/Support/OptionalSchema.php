<?php

namespace Modules\AcademicCore\Support;

use Illuminate\Support\Facades\Schema;

/**
 * "Does this optional table / column exist?" — memoised.
 *
 * The student timeline and the early-warning flags read tables that belong to other modules
 * (student care, notebook checks, library ...). A school that has not run those migrations, or a
 * module that is switched off, must not turn the profile into a 500; and asking the database
 * `information_schema` once per table per page would itself cost queries, so each answer is
 * remembered for the life of the process (flush() for tests that create/drop tables).
 */
final class OptionalSchema
{
    /** @var array<string,bool>|null table name => true, loaded with ONE query the first time any table is asked about */
    private static ?array $tables = null;

    /** @var array<string,list<string>> */
    private static array $columns = [];

    public static function has(string $table, ?string $column = null): bool
    {
        if (self::$tables === null) {
            try {
                self::$tables = array_fill_keys(array_map(fn ($t) => (string) ($t['name'] ?? ''), Schema::getTables()), true);
            } catch (\Throwable) {
                self::$tables = [];
            }
        }

        if (! isset(self::$tables[$table])) {
            return false;
        }

        if ($column === null) {
            return true;
        }

        if (! array_key_exists($table, self::$columns)) {
            try {
                self::$columns[$table] = Schema::getColumnListing($table);
            } catch (\Throwable) {
                self::$columns[$table] = [];
            }
        }

        return in_array($column, self::$columns[$table], true);
    }

    public static function flush(): void
    {
        self::$tables = null;
        self::$columns = [];
    }
}
