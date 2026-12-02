<?php

namespace Modules\OnlineExam\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;

/**
 * An online exam. Questions are attached from the question bank via the
 * online_exam_questions pivot. Total mark is derived from the attached questions.
 * Year-scoped.
 */
class OnlineExam extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $table = 'online_exams';

    protected $fillable = [
        'class_id', 'section_id', 'subject_id', 'title', 'exam_date',
        'start_time', 'end_time', 'duration_minutes', 'instruction',
        'auto_mark', 'is_published', 'academic_year_id', 'created_by',
    ];

    protected $casts = [
        'exam_date' => 'date',
        'auto_mark' => 'boolean',
        'is_published' => 'boolean',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** Attached question-bank items, ordered by their assigned position. */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(QuestionBank::class, 'online_exam_questions', 'online_exam_id', 'question_bank_id')
            ->withPivot('position')
            ->withTimestamps()
            ->orderBy('online_exam_questions.position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(OnlineExamAttempt::class);
    }

    public function scopePublished($q)
    {
        return $q->where('is_published', true);
    }

    /** Published AND has at least one question: the only exams a student may be offered. */
    public function scopeTakeable($q)
    {
        return $q->where('is_published', true)->whereHas('questions');
    }

    /** Sum of the marks of the attached questions. */
    public function totalMarks(): float
    {
        // `total_marks_sum` is set by list queries (withSum) to avoid one query per row.
        if (array_key_exists('total_marks_sum', $this->attributes)) {
            return (float) $this->attributes['total_marks_sum'];
        }

        return (float) $this->questions->sum('marks');
    }

    /**
     * Question count / mark total straight from the pivot join. (Counting the ordered
     * questions() relation directly puts its ORDER BY into an aggregate query, which
     * MySQL's ONLY_FULL_GROUP_BY rejects.)
     */
    public function questionCount(): int
    {
        return (int) $this->questions()->reorder()->count();
    }

    public function questionMarks(): float
    {
        return (float) $this->questions()->reorder()->sum('question_banks.marks');
    }

    /** An exam can be published (and taken) only with questions worth some marks. */
    public function canBePublished(): bool
    {
        return $this->exists && $this->questionCount() > 0 && $this->questionMarks() > 0;
    }

    // ---------------------------------------------------------------- sitting window (QA O-1)

    /** When students may start: the exam date at start_time (midnight when no start time). Null = no date set, so no window. */
    public function opensAt(): ?Carbon
    {
        if (! $this->exam_date) {
            return null;
        }

        return $this->exam_date->copy()->setTimeFromTimeString($this->start_time ?: '00:00:00');
    }

    /** When the sitting ends: exam date at end_time (end of that day when no end time). */
    public function closesAt(): ?Carbon
    {
        if (! $this->exam_date) {
            return null;
        }

        return $this->end_time
            ? $this->exam_date->copy()->setTimeFromTimeString($this->end_time)
            : $this->exam_date->copy()->endOfDay();
    }

    /** 'open' | 'upcoming' | 'closed' relative to now. An exam with no date is always open. */
    public function windowState(?Carbon $now = null): string
    {
        $now ??= now();

        if ($this->opensAt() && $now->lt($this->opensAt())) {
            return 'upcoming';
        }

        if ($this->closesAt() && $now->gt($this->closesAt())) {
            return 'closed';
        }

        return 'open';
    }

    /**
     * The moment an attempt stops accepting answers: the sooner of "started +
     * duration" and the exam's own end time. Null = no limit at all.
     */
    public function deadlineFor(OnlineExamAttempt $attempt): ?Carbon
    {
        $limits = [];

        if ($this->duration_minutes) {
            $limits[] = $attempt->startedAt()->copy()->addMinutes((int) $this->duration_minutes);
        }

        if ($this->end_time && $this->closesAt()) {
            $limits[] = $this->closesAt();
        }

        if ($limits === [] && $this->closesAt()) {
            $limits[] = $this->closesAt();
        }

        return $limits === [] ? null : collect($limits)->sortBy(fn (Carbon $c) => $c->getTimestamp())->first();
    }
}
