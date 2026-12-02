<?php

namespace Modules\AcademicCore\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentCategory;

class StudentCategoryController extends LookupController
{
    protected function modelClass(): string
    {
        return StudentCategory::class;
    }

    protected function routeBase(): string
    {
        return 'academic.student-categories';
    }

    protected function titleKey(): string
    {
        return 'a1.student_categories';
    }

    protected function inUse(Model $model): bool
    {
        return Student::withTrashed()->where('student_category_id', $model->id)->exists();
    }
}
