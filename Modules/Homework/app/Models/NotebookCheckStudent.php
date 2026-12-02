<?php

namespace Modules\Homework\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AcademicCore\Models\Student;

/**
 * What a teacher found in ONE student's notebook during a NotebookCheck. Optional detail:
 * a check may have none (class-level "quick count"). Owned by its check, so no trash of its own.
 */
class NotebookCheckStudent extends Model
{
    public const CHECKED = 'checked';

    public const NOT_SUBMITTED = 'not_submitted';

    public const INCOMPLETE = 'incomplete';

    public const ABSENT = 'absent';

    public const STATUSES = [self::CHECKED, self::NOT_SUBMITTED, self::INCOMPLETE, self::ABSENT];

    /**
     * Statuses that mean "the teacher actually looked at this notebook". A notebook that was found
     * incomplete was still checked; one that was not handed in, or whose owner was absent, was not.
     * checked_count of a detailed check is the number of rows with one of these.
     */
    public const COUNTED = [self::CHECKED, self::INCOMPLETE];

    protected $table = 'notebook_check_students';

    protected $fillable = ['notebook_check_id', 'student_id', 'status', 'remark', 'marks', 'grade'];

    protected $casts = ['marks' => 'decimal:2'];

    public function check(): BelongsTo
    {
        return $this->belongsTo(NotebookCheck::class, 'notebook_check_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function statusLabel(): string
    {
        return in_array($this->status, self::STATUSES, true) ? __('p7.status_'.$this->status) : (string) $this->status;
    }

    /** @return array<string,string> status => translated label, for a select. */
    public static function statusOptions(): array
    {
        $out = [];
        foreach (self::STATUSES as $s) {
            $out[$s] = __('p7.status_'.$s);
        }

        return $out;
    }
}
