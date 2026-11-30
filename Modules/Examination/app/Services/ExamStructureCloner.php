<?php

namespace Modules\Examination\Services;

use Modules\Examination\Models\ExamType;
use Modules\Examination\Models\GradeScale;

/**
 * Gives a new session the previous session's exam types and grade scale.
 * Without them a new session cannot create an exam (no type to pick) or turn a
 * mark into a grade. Matched by name, so running it twice adds nothing.
 */
class ExamStructureCloner
{
    public function clone(int $fromYear, int $toYear): void
    {
        $types = ExamType::allYears()->where('academic_year_id', $toYear)->pluck('name')->all();

        foreach (ExamType::allYears()->where('academic_year_id', $fromYear)->orderBy('id')->get() as $type) {
            if (! in_array($type->name, $types, true)) {
                ExamType::create(['name' => $type->name, 'is_active' => $type->is_active, 'academic_year_id' => $toYear]);
            }
        }

        $grades = GradeScale::allYears()->where('academic_year_id', $toYear)->pluck('name')->all();

        foreach (GradeScale::allYears()->where('academic_year_id', $fromYear)->orderBy('id')->get() as $grade) {
            if (! in_array($grade->name, $grades, true)) {
                GradeScale::create([
                    'name' => $grade->name, 'gpa' => $grade->gpa,
                    'mark_from' => $grade->mark_from, 'mark_upto' => $grade->mark_upto,
                    'academic_year_id' => $toYear,
                ]);
            }
        }
    }
}
