<?php

namespace Modules\Dormitory\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;

/** A student's dormitory room allocation for the active academic year. */
class StudentDormitory extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['student_id', 'dormitory_room_id', 'academic_year_id'];

    public function student(): BelongsTo
    {
        // withTrashed(): a student or room moved to the trash must not blank out the allocation row.
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(DormitoryRoom::class, 'dormitory_room_id')->withTrashed();
    }

    public function activityLabel(): string
    {
        return ($this->student?->full_name ?? '#'.$this->student_id).' — Room '.($this->room?->room_no ?? '#'.$this->dormitory_room_id);
    }
}
