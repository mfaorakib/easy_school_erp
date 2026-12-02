<?php

namespace Modules\Timetable\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\HumanResource\Models\Staff;

/**
 * A proxy (substitute) class: one teacher took another teacher's class for one period on one date.
 * Year-scoped, soft-deleted, activity-logged.
 *
 * The class / section / period / subject are copied off the timetable slot, so the record keeps
 * its meaning after the timetable is edited. At most one LIVE proxy (assigned or taken) exists per
 * class + section + period + date; cancelled and trashed ones do not count.
 */
class ProxyClass extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_TAKEN = 'taken';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [self::STATUS_ASSIGNED, self::STATUS_TAKEN, self::STATUS_CANCELLED];

    public const REASONS = ['leave', 'absent', 'training', 'official_duty', 'other'];

    protected $fillable = [
        'academic_year_id', 'date', 'timetable_entry_id', 'class_id', 'section_id', 'class_period_id', 'subject_id',
        'absent_teacher_id', 'substitute_teacher_id', 'reason', 'notes', 'status', 'taken_at', 'recorded_by',
    ];

    protected $casts = [
        'date' => 'date',
        'taken_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // The unique `active_slot` is what makes a double booking impossible even under a race.
        static::saving(function (self $proxy) {
            $proxy->active_slot = $proxy->computeActiveSlot();
        });

        // A soft delete is a plain UPDATE that does not run `saving`: free the slot by hand.
        static::deleted(function (self $proxy) {
            if (! $proxy->isForceDeleting() && $proxy->active_slot !== null) {
                DB::table($proxy->getTable())->where('id', $proxy->getKey())->update(['active_slot' => null]);
                $proxy->active_slot = null;
                $proxy->syncOriginalAttribute('active_slot');
            }
        });

        // Bringing a proxy back must not create a second live proxy for the same class and period.
        static::restoring(function (self $proxy) {
            if ($proxy->status !== self::STATUS_CANCELLED && static::liveForSlot(
                (int) $proxy->class_id, (int) $proxy->section_id, (int) $proxy->class_period_id, $proxy->date->toDateString()
            )->whereKeyNot($proxy->getKey())->exists()) {
                throw ValidationException::withMessages(['restore' => __('p6.err_restore_slot_taken')]);
            }
        });
    }

    /** "class-section-period-date" while the proxy counts, null once it is cancelled or trashed. */
    public function computeActiveSlot(): ?string
    {
        if ($this->status === self::STATUS_CANCELLED || $this->trashed() || ! $this->date) {
            return null;
        }

        return sprintf('%d-%d-%d-%s', $this->class_id, $this->section_id, $this->class_period_id, $this->date->toDateString());
    }

    // ---- relations (withTrashed: history must keep its names after a teacher / class is removed) ----

    public function entry(): BelongsTo
    {
        return $this->belongsTo(TimetableEntry::class, 'timetable_entry_id')->withTrashed();
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ClassPeriod::class, 'class_period_id')->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function absentTeacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'absent_teacher_id')->withTrashed();
    }

    public function substituteTeacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'substitute_teacher_id')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** The relations a list/report row shows, in one eager-load call. */
    public const LIST_WITH = [
        'schoolClass:id,name', 'section:id,name', 'period:id,name,start_time,end_time,position', 'subject:id,name',
        'absentTeacher:id,user_id,full_name', 'substituteTeacher:id,user_id,full_name',
        'absentTeacher.user:id,name', 'substituteTeacher.user:id,name',
    ];

    // ---- scopes ----

    /** Not cancelled: the proxies that actually cover a class (assigned or already taken). */
    public function scopeLive($q)
    {
        return $q->where($this->qualifyColumn('status'), '!=', self::STATUS_CANCELLED);
    }

    public static function liveForSlot(int $classId, int $sectionId, int $periodId, string $date)
    {
        return static::query()->live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->where('class_period_id', $periodId)->whereDate('date', $date);
    }

    /** Proxies this teacher COVERED (took someone else's class). Cancelled ones are left out. */
    public function scopeGivenBy($q, int $staffId)
    {
        return $q->live()->where($this->qualifyColumn('substitute_teacher_id'), $staffId);
    }

    /** Proxies in which this teacher's own class was covered by someone else. Cancelled ones are left out. */
    public function scopeReceivedBy($q, int $staffId)
    {
        return $q->live()->where($this->qualifyColumn('absent_teacher_id'), $staffId);
    }

    /** Dates from..to inclusive; either end may be null (open). */
    public function scopeBetween($q, $from = null, $to = null)
    {
        $col = $this->qualifyColumn('date');

        return $q->when($from, fn ($q) => $q->whereDate($col, '>=', $from))
            ->when($to, fn ($q) => $q->whereDate($col, '<=', $to));
    }

    // ---- state ----

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isTaken(): bool
    {
        return $this->status === self::STATUS_TAKEN;
    }

    /** "5 A · P2" for lists and notifications. */
    public function slotLabel(): string
    {
        return trim(($this->schoolClass?->name ?? '?').' '.($this->section?->name ?? '')).' · '.($this->period?->name ?? '?');
    }

    public function activityLabel(): string
    {
        return ($this->date?->toDateString() ?? '?').' '.$this->slotLabel().' — '
            .($this->absentTeacher?->displayName() ?? '—').' → '.($this->substituteTeacher?->displayName() ?? '#'.$this->substitute_teacher_id);
    }
}
