<?php

namespace Modules\Examination\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\Classroom;

/**
 * One person on one exam duty (invigilating a room, or a gate/hall post) for one sitting.
 * Year-scoped. Attending a duty is what earns the honorarium in Payroll → Extra duties.
 */
class ExamDuty extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_ATTENDED = 'attended';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [self::STATUS_ASSIGNED, self::STATUS_ATTENDED, self::STATUS_ABSENT, self::STATUS_CANCELLED];

    public const ROLES = ['invigilator', 'chief_invigilator', 'hall_supervisor', 'other'];

    protected $fillable = [
        'exam_id', 'duty_date', 'shift', 'start_time', 'end_time', 'classroom_id', 'teacher_id',
        'role', 'notes', 'status', 'attended_at', 'recorded_by', 'academic_year_id',
    ];

    protected $casts = [
        'duty_date' => 'date',
        'attended_at' => 'datetime',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class)->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'teacher_id')->withTrashed();
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isAttended(): bool
    {
        return $this->status === self::STATUS_ATTENDED;
    }

    /** "09:00 – 12:00". */
    public function timeLabel(): string
    {
        return substr((string) $this->start_time, 0, 5).' – '.substr((string) $this->end_time, 0, 5);
    }

    /** The room, or a note that this is a post rather than a room. */
    public function placeLabel(): string
    {
        return $this->classroom?->room_no ? (string) $this->classroom->room_no : '—';
    }

    public function scopeActiveDuties($q)
    {
        return $q->where('status', '!=', self::STATUS_CANCELLED);
    }

    public function activityLabel(): string
    {
        return ($this->teacher?->full_name ?? '#'.$this->teacher_id).' — '.$this->duty_date?->format('Y-m-d');
    }
}
