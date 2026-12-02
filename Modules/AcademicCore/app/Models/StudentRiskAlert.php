<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bookkeeping for `students:risk-scan`: a critical flag that a class teacher has been told about. */
class StudentRiskAlert extends Model
{
    protected $fillable = ['student_id', 'code', 'severity', 'since', 'notified_at', 'cleared_at'];

    protected $casts = ['since' => 'date', 'notified_at' => 'datetime', 'cleared_at' => 'datetime'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
