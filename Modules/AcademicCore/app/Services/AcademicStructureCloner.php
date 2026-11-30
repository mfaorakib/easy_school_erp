<?php

namespace Modules\AcademicCore\Services;

use Modules\AcademicCore\Models\ClassSection;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentCategory;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;

/**
 * Copies a school's academic structure from one session into another.
 *
 * Classes, sections, subjects and the rest are stored once per session, so a new
 * session that nobody copied them into has no classes at all - nothing could be
 * scheduled, marked or promoted into it. This gives the new session the same
 * shape as the old one.
 *
 * Safe to run again: anything already present in the target is matched (classes
 * by the source they were copied from, the rest by name) and reused, never
 * duplicated.
 *
 * The last step re-points enrolments that already exist in the target session.
 * Before sessions could be copied, promoting students "into" a new session filed
 * them under the OLD session's class rows, which the new session cannot see; once
 * its own classes exist those enrolments are moved onto them.
 */
class AcademicStructureCloner
{
    public function clone(int $fromYear, int $toYear): void
    {
        $classMap = $this->classes($fromYear, $toYear);
        $sectionMap = $this->sections($fromYear, $toYear);
        $groupMap = $this->named(StudentGroup::class, $fromYear, $toYear);
        $this->named(StudentCategory::class, $fromYear, $toYear);
        $subjectMap = $this->subjects($fromYear, $toYear);

        $this->classSections($fromYear, $toYear, $classMap, $sectionMap);
        $this->subjectAssignments($fromYear, $toYear, $classMap, $sectionMap, $subjectMap, $groupMap);
        $this->repointEnrolments($toYear, $classMap, $sectionMap);
    }

    /** @return array<int,int> source class id => target class id */
    private function classes(int $from, int $to): array
    {
        $existing = SchoolClass::allYears()->where('academic_year_id', $to)->get();
        $map = [];

        foreach (SchoolClass::allYears()->where('academic_year_id', $from)->orderBy('position')->orderBy('id')->get() as $class) {
            $target = $existing->firstWhere('template_id', $class->id) ?? $existing->firstWhere('name', $class->name);

            $target ??= SchoolClass::create([
                'name' => $class->name,
                'pass_mark' => $class->pass_mark,
                'position' => $class->position,
                'is_active' => $class->is_active,
                'academic_year_id' => $to,
                'template_id' => $class->id,
            ]);

            $map[$class->id] = $target->id;
        }

        return $map;
    }

    /** @return array<int,int> */
    private function sections(int $from, int $to): array
    {
        $existing = Section::allYears()->where('academic_year_id', $to)->get();
        $map = [];

        foreach (Section::allYears()->where('academic_year_id', $from)->orderBy('id')->get() as $section) {
            $target = $existing->firstWhere('name', $section->name)
                ?? Section::create([
                    'name' => $section->name,
                    'capacity' => $section->capacity,
                    'is_active' => $section->is_active,
                    'academic_year_id' => $to,
                ]);

            $map[$section->id] = $target->id;
        }

        return $map;
    }

    /** @return array<int,int> */
    private function subjects(int $from, int $to): array
    {
        $existing = Subject::allYears()->where('academic_year_id', $to)->get();
        $map = [];

        foreach (Subject::allYears()->where('academic_year_id', $from)->orderBy('id')->get() as $subject) {
            $target = $existing->firstWhere('name', $subject->name)
                ?? Subject::create([
                    'name' => $subject->name,
                    'code' => $subject->code,
                    'type' => $subject->type,
                    'has_practical' => $subject->has_practical,
                    'pass_mark' => $subject->pass_mark,
                    'is_active' => $subject->is_active,
                    'academic_year_id' => $to,
                ]);

            $map[$subject->id] = $target->id;
        }

        return $map;
    }

    /**
     * Name-only lookups (student groups, categories).
     *
     * @param  class-string  $model
     * @return array<int,int>
     */
    private function named(string $model, int $from, int $to): array
    {
        $existing = $model::allYears()->where('academic_year_id', $to)->get();
        $map = [];

        foreach ($model::allYears()->where('academic_year_id', $from)->orderBy('id')->get() as $row) {
            $target = $existing->firstWhere('name', $row->name)
                ?? $model::create(['name' => $row->name, 'is_active' => $row->is_active, 'academic_year_id' => $to]);

            $map[$row->id] = $target->id;
        }

        return $map;
    }

    private function classSections(int $from, int $to, array $classMap, array $sectionMap): void
    {
        foreach (ClassSection::allYears()->where('academic_year_id', $from)->get() as $pair) {
            if (! isset($classMap[$pair->class_id], $sectionMap[$pair->section_id])) {
                continue;
            }

            ClassSection::allYears()->firstOrCreate([
                'class_id' => $classMap[$pair->class_id],
                'section_id' => $sectionMap[$pair->section_id],
                'academic_year_id' => $to,
            ]);
        }
    }

    private function subjectAssignments(int $from, int $to, array $classMap, array $sectionMap, array $subjectMap, array $groupMap): void
    {
        foreach (SubjectAssignment::allYears()->where('academic_year_id', $from)->get() as $row) {
            if (! isset($classMap[$row->class_id], $sectionMap[$row->section_id], $subjectMap[$row->subject_id])) {
                continue;
            }

            SubjectAssignment::allYears()->firstOrCreate(
                [
                    'class_id' => $classMap[$row->class_id],
                    'section_id' => $sectionMap[$row->section_id],
                    'subject_id' => $subjectMap[$row->subject_id],
                    'student_group_id' => $row->student_group_id ? ($groupMap[$row->student_group_id] ?? null) : null,
                    'academic_year_id' => $to,
                ],
                ['teacher_id' => $row->teacher_id, 'is_active' => $row->is_active],
            );
        }
    }

    private function repointEnrolments(int $to, array $classMap, array $sectionMap): void
    {
        foreach ($classMap as $source => $target) {
            if ($source !== $target) {
                StudentRecord::allYears()->where('academic_year_id', $to)->where('class_id', $source)
                    ->update(['class_id' => $target]);
            }
        }

        foreach ($sectionMap as $source => $target) {
            if ($source !== $target) {
                StudentRecord::allYears()->where('academic_year_id', $to)
                    ->whereIn('class_id', array_values($classMap))->where('section_id', $source)
                    ->update(['section_id' => $target]);
            }
        }
    }
}
