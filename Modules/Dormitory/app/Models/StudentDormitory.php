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
    use BelongsToAcademicYear, SoftDeletes, LogsActivity;

    protected $fillable = ['student_id', 'dormitory_room_id', 'academic_year_id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(DormitoryRoom::class, 'dormitory_room_id');
    }

    public function activityLabel(): string
    {
        return ($this->student?->full_name ?? '#'.$this->student_id).' — Room '.($this->room?->room_no ?? '#'.$this->dormitory_room_id);
    }
}
