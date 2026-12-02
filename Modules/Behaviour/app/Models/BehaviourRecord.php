<?php

namespace Modules\Behaviour\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;

class BehaviourRecord extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = [
        'student_id', 'behaviour_type_id', 'incident_date', 'comment', 'points', 'academic_year_id', 'created_by',
    ];

    protected $casts = ['incident_date' => 'date', 'points' => 'decimal:2'];

    public function student(): BelongsTo
    {
        // withTrashed(): a student or type moved to the trash must not blank out the record.
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(BehaviourType::class, 'behaviour_type_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activityLabel(): string
    {
        return ($this->student?->full_name ?? '#'.$this->student_id).' — '.($this->type?->title ?? '').' ('.$this->incident_date?->toDateString().')';
    }
}
