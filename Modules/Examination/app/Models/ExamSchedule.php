<?php

namespace Modules\Examination\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;

class ExamSchedule extends Model
{
    use BelongsToAcademicYear, SoftDeletes;

    protected $fillable = [
        'exam_id', 'class_id', 'section_id', 'subject_id',
        'exam_date', 'start_time', 'end_time', 'room',
        'full_mark', 'pass_mark',
        'practical_full_mark', 'practical_pass_mark',
        'practical_date', 'practical_start_time', 'practical_end_time',
        'academic_year_id',
    ];

    protected $casts = [
        'exam_date' => 'date',
        'practical_date' => 'date',
        'full_mark' => 'decimal:2',
        'pass_mark' => 'decimal:2',
        'practical_full_mark' => 'decimal:2',
        'practical_pass_mark' => 'decimal:2',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * How long the paper runs, in minutes, or null when either end is unset.
     *
     * Every screen that shows a duration goes through this so they cannot drift
     * apart. start_time/end_time are plain TIME columns (no date), so an exam
     * ending after midnight would subtract to a negative -- that is not a real
     * sitting, so it reads as null rather than a nonsense number.
     */
    public function durationMinutes(): ?int
    {
        return self::minutesBetween($this->start_time, $this->end_time);
    }

    /** The same for the practical sitting. */
    public function practicalDurationMinutes(): ?int
    {
        return self::minutesBetween($this->practical_start_time, $this->practical_end_time);
    }

    /** Whether this subject is examined with a practical paper as well. */
    public function hasPractical(): bool
    {
        return $this->practical_full_mark !== null && (float) $this->practical_full_mark > 0;
    }

    /** The subject's total across both papers -- what a mark is measured against. */
    public function combinedFullMark(): float
    {
        return (float) $this->full_mark + (float) ($this->practical_full_mark ?? 0);
    }

    private static function minutesBetween($start, $end): ?int
    {
        if (! $start || ! $end) {
            return null;
        }

        $s = strtotime((string) $start);
        $e = strtotime((string) $end);

        if ($s === false || $e === false || $e <= $s) {
            return null;
        }

        return (int) round(($e - $s) / 60);
    }
}
