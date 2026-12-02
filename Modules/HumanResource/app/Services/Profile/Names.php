<?php

namespace Modules\HumanResource\Services\Profile;

use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\HumanResource\Models\Staff;

/**
 * id => name lookups that ignore the academic-year scope and the trash.
 *
 * Classes, sections, subjects, periods, rooms and exams are stored per session, so a record
 * of last year points at a row the active-session scope hides — a plain relation would come
 * back null. History must keep its names, so the profile resolves them here, one query per
 * kind per page.
 */
final class Names
{
    /**
     * @param  class-string  $model
     * @param  iterable<int|null>  $ids
     * @return array<int,string>
     */
    public static function of(string $model, iterable $ids, string $column = 'name'): array
    {
        $ids = collect($ids)->filter()->unique()->values();

        if ($ids->isEmpty() || ! class_exists($model)) {
            return [];
        }

        $query = (new $model)->newQuery()->withoutGlobalScopes();

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $query->withTrashed();
        }

        return $query->whereIn('id', $ids)->pluck($column, 'id')->map(fn ($v) => (string) $v)->all();
    }

    /** @return array<int,string> */
    public static function staff(iterable $ids): array
    {
        return self::of(Staff::class, $ids, 'full_name');
    }
}
