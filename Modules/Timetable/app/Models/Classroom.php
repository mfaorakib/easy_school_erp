<?php

namespace Modules\Timetable\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A physical room. Year-scoped. */
class Classroom extends Model
{
    use BelongsToAcademicYear, SoftDeletes, LogsActivity;

    protected $fillable = ['room_no', 'capacity', 'is_active', 'academic_year_id'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function activityLabel(): string
    {
        return (string) $this->room_no;
    }
}
