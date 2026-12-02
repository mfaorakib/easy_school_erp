<?php

namespace Modules\Homework\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\Homework\Enums\NotebookKind;
use Modules\HumanResource\Models\Staff;

/**
 * One notebook (copy / khata) check: a teacher looked through a class + section's notebooks
 * for a subject on a day. Header only; the optional per-student detail is NotebookCheckStudent.
 */
class NotebookCheck extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $table = 'notebook_checks';

    protected $fillable = [
        'check_date', 'teacher_id', 'class_id', 'section_id', 'subject_id', 'kind',
        'total_students', 'checked_count', 'remarks', 'recorded_by', 'academic_year_id',
    ];

    protected $casts = [
        'check_date' => 'date',
        'total_students' => 'integer',
        'checked_count' => 'integer',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'teacher_id')->withTrashed();
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function students(): HasMany
    {
        return $this->hasMany(NotebookCheckStudent::class, 'notebook_check_id');
    }

    /** Checks done by one staff member. */
    public function scopeBy(Builder $query, int $staffId): Builder
    {
        return $query->where($this->getTable().'.teacher_id', $staffId);
    }

    /** Checks dated within [$from, $to] (either end may be null = open). Dates as Y-m-d. */
    public function scopeBetween(Builder $query, ?string $from = null, ?string $to = null): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->whereDate($this->getTable().'.check_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate($this->getTable().'.check_date', '<=', $to));
    }

    public function kindEnum(): ?NotebookKind
    {
        return NotebookKind::tryFrom((string) $this->kind);
    }

    public function kindLabel(): string
    {
        return $this->kindEnum()?->label() ?? (string) $this->kind;
    }

    /** True when the teacher ticked students one by one rather than typing a count. */
    public function hasDetail(): bool
    {
        return $this->relationLoaded('students') ? $this->students->isNotEmpty() : $this->students()->exists();
    }

    /** Shown in the activity log and in flash messages. */
    public function activityLabel(): string
    {
        return trim(($this->check_date?->format('Y-m-d') ?? '').' · #'.$this->getKey());
    }
}
