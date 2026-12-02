<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\Subject;
use Modules\HumanResource\Models\Staff;

/**
 * id => name maps that ignore the active academic year.
 *
 * Classes, sections, subjects, periods and rooms are stored once PER SESSION and carry a
 * global scope that hides every session but the active one. A profile that opens last
 * year's class would therefore read null for its class, subject and room names. These
 * helpers bypass that scope (and include trashed rows: history keeps its names), and
 * cost one query per call however many ids are passed.
 */
final class Lookups
{
    /** @return array<int,string> */
    public static function classes(iterable $ids): array
    {
        return self::names(SchoolClass::class, $ids);
    }

    /** @return array<int,string> */
    public static function sections(iterable $ids): array
    {
        return self::names(Section::class, $ids);
    }

    /** @return array<int,string> */
    public static function subjects(iterable $ids): array
    {
        return self::names(Subject::class, $ids);
    }

    /** @return array<int,string> */
    public static function groups(iterable $ids): array
    {
        return self::names(StudentGroup::class, $ids);
    }

    /** @return array<int,string> */
    public static function staff(iterable $ids): array
    {
        return self::names(Staff::class, $ids, 'full_name');
    }

    /** @return array<int,string> */
    public static function names(string $model, iterable $ids, string $column = 'name'): array
    {
        $ids = collect($ids)->filter()->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        /** @var Model $instance */
        $instance = new $model;
        $query = $model::query();

        if (method_exists($instance, 'scopeAllYears')) {
            $query->allYears();
        }

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $query->withTrashed();
        }

        return $query->whereIn($instance->getQualifiedKeyName(), $ids)->pluck($column, $instance->getKeyName())->all();
    }
}
