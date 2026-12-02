<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** Who collected a student before the end of the school day, when, and why. */
class StudentPickupLog extends Model
{
    use CareRecord;

    protected $fillable = [
        'student_id', 'student_contact_id', 'picked_up_by', 'was_authorised', 'picked_up_at', 'reason', 'notes', 'recorded_by',
    ];

    protected $casts = ['picked_up_at' => 'datetime', 'was_authorised' => 'boolean'];

    public function careLoggableColumns(): array
    {
        return ['picked_up_by', 'was_authorised', 'picked_up_at'];
    }

    public function careLabel(): string
    {
        return __('p9.pickup').' — '.$this->picked_up_by;
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(StudentContact::class, 'student_contact_id')->withTrashed();
    }
}
