<?php

namespace Modules\HumanResource\Services\Profile;

use Illuminate\Support\Facades\Schema;

/**
 * "Does this module's table exist?" for the staff profile.
 *
 * The profile reads from a dozen modules and must simply hide a section whose module is
 * not installed. Schema::hasTable() is one information_schema query per call; this reads
 * the whole table list once per process and answers from memory.
 */
final class Tables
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

    /** True when the model class is installed AND its table exists. */
    public static function model(string $class, string ...$tables): bool
    {
        return class_exists($class) && self::has(...$tables);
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
