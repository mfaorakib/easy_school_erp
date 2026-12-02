<?php

namespace Modules\AcademicCore\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\SubjectAssignment;

class StudentGroupController extends LookupController
{
    protected function modelClass(): string
    {
        return StudentGroup::class;
    }

    protected function routeBase(): string
    {
        return 'academic.student-groups';
    }

    protected function titleKey(): string
    {
        return 'a1.student_groups';
    }

    protected function inUse(Model $model): bool
    {
        return Student::withTrashed()->where('student_group_id', $model->id)->exists()
            || SubjectAssignment::allYears()->where('student_group_id', $model->id)->exists();
    }
}
