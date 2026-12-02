<?php

namespace Modules\Leave\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A leave category with an annual day quota. Year-scoped. */
class LeaveType extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'days_allowed', 'is_active', 'for_students', 'academic_year_id'];

    protected $casts = ['is_active' => 'boolean', 'for_students' => 'boolean'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Active types a student may request (the student/guardian portal's dropdown). */
    public function scopeForStudents($q)
    {
        return $q->where('is_active', true)->where('for_students', true);
    }
}
