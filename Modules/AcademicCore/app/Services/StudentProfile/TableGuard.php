<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Support\Facades\Schema;

/**
 * "Does this module's table exist?" for the student profile.
 *
 * The profile reads from a dozen modules and must simply hide a tab whose module
 * is not installed. Schema::hasTable() is one information_schema query per call,
 * which would cost a dozen queries on every page view; this reads the whole table
 * list once per request and answers from memory.
 */
final class TableGuard
{
    /** @var array<string,int>|null */
    private static ?array $names = null;

    public static function has(string ...$tables): bool
    {
        self::$names ??= self::load();

        foreach ($tables as $table) {
            if (! isset(self::$names[$table])) {
                return false;
            }
        }

        return true;
    }

    public static function flush(): void
    {
        self::$names = null;
    }

    /** @return array<string,int> */
    private static function load(): array
    {
        try {
            return array_flip(array_map(fn ($t) => (string) $t['name'], Schema::getTables()));
        } catch (\Throwable) {
            return [];
        }
    }
}
