<?php

namespace Modules\AcademicCore\Models\Concerns;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\Access\Support\ActivityLogger;
use Modules\AcademicCore\Models\Student;

/**
 * What every student-care table has in common: it belongs to one student, remembers who
 * recorded it, is soft-deleted and is written to the activity log.
 *
 * Care data is sensitive (health, counselling, who may collect a child), and the activity
 * log is readable by anyone holding `activity_log.view`. So an "updated" entry never carries
 * the new values: a model lists the few harmless columns it may show in
 * careLoggableColumns(), and a change to anything else is logged without values
 * (see logQuietUpdate(), called by the care controllers).
 */
trait CareRecord
{
    use LogsActivity, SoftDeletes;

    /** @return list<string> the columns whose old/new value may appear in the activity log */
    public function careLoggableColumns(): array
    {
        return [];
    }

    /** Read by LogsActivity: only these columns are written into an "updated" entry. */
    public function activityLoggableFillable(): array
    {
        return $this->careLoggableColumns();
    }

    public function student(): BelongsTo
    {
        // withTrashed(): a record must keep naming a student that was moved to the trash.
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** One-line description of this record for lists, logs and flash messages (never the sensitive text). */
    abstract public function careLabel(): string;

    public function activityLabel(): string
    {
        return ($this->student?->full_name ?? '#'.$this->student_id).' — '.$this->careLabel();
    }

    /**
     * An edit that only touched sensitive columns leaves LogsActivity with nothing it may
     * show, so it logs nothing at all. The audit trail still has to say who edited it.
     */
    public function logQuietUpdate(): void
    {
        if ($this->wasChanged() && ! $this->wasChanged($this->careLoggableColumns() ?: ['__none__'])) {
            ActivityLogger::log(
                Str::snake(class_basename($this)).'.updated',
                "Updated {$this->activityNoun()} \"{$this->activityLabelForLog()}\".",
                $this
            );
        }
    }
}
