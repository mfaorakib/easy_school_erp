<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Support\Facades\DB;

/**
 * "Does this student already have money, marks or attendance on record?" — in two queries.
 *
 * The profile page, the delete guard and the bulk delete all ask this. Asking table by table
 * (does it exist? has it a student_id column? a deleted_at column? any row?) cost four queries
 * for each of nine tables on every profile view; the column question is answered once from
 * information_schema and the nine row questions go out as one UNION ALL.
 */
final class StudentHistory
{
    /**
     * @param  array<string,string>  $tables  table => translation key of the reason
     * @return list<string> translated reasons, each once, in table order
     */
    public static function reasons(int $studentId, array $tables): array
    {
        $present = array_values(array_filter(array_keys($tables), fn ($t) => TableGuard::has($t)));

        if ($present === []) {
            return [];
        }

        $columns = DB::table('information_schema.columns')
            ->whereRaw('table_schema = schema()')
            ->whereIn('table_name', $present)
            ->whereIn('column_name', ['student_id', 'deleted_at'])
            ->selectRaw('table_name as t, column_name as c')
            ->get()
            ->groupBy('t')
            ->map(fn ($rows) => $rows->pluck('c')->all());

        $parts = [];
        $bindings = [];

        foreach ($present as $table) {
            $has = $columns->get($table, []);

            if (! in_array('student_id', $has, true)) {
                continue;
            }

            $parts[] = 'select ? as t where exists (select 1 from `'.str_replace('`', '', $table).'` where student_id = ?'
                .(in_array('deleted_at', $has, true) ? ' and deleted_at is null' : '').')';
            $bindings[] = $table;
            $bindings[] = $studentId;
        }

        if ($parts === []) {
            return [];
        }

        $found = array_flip(array_map(fn ($r) => $r->t, DB::select(implode(' union all ', $parts), $bindings)));

        $reasons = [];
        foreach ($tables as $table => $key) {
            if (isset($found[$table])) {
                $reasons[__($key)] = __($key);
            }
        }

        return array_values($reasons);
    }
}
