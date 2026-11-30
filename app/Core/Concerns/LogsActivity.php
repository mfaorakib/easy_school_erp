<?php

namespace App\Core\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Access\Models\ActivityLog;
use Modules\Access\Support\ActivityLogger;

/**
 * Apply to any model whose create/update/delete should appear in the
 * Activity Log automatically, instead of a controller having to remember to
 * call ActivityLogger::log() by hand.
 *
 * The action name is derived from the model's short class name, e.g.
 * "Modules\AcademicCore\Models\Student" -> "student.created". The
 * human-readable label defaults to name/title/full_name/label/receipt_no
 * (first one present) — override activityLabel() on the model for anything
 * more specific (e.g. combining a receipt number with the payer's name).
 *
 * Only attribute changes present in $fillable are recorded on update, so
 * incidental timestamp/counter columns never show up as noise.
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model) {
            ActivityLogger::log(
                static::activityAction('created'),
                "Created {$model->activityNoun()} \"{$model->activityLabelForLog()}\".",
                $model
            );
        });

        static::updated(function (Model $model) {
            $loggable = method_exists($model, 'activityLoggableFillable')
                ? $model->activityLoggableFillable()
                : $model->getFillable();

            $changes = array_intersect_key($model->getChanges(), array_flip($loggable));
            unset($changes['updated_at']);

            if (empty($changes)) {
                return;
            }

            ActivityLogger::log(
                static::activityAction('updated'),
                "Updated {$model->activityNoun()} \"{$model->activityLabelForLog()}\".",
                $model,
                ['changes' => $changes]
            );
        });

        static::deleted(function (Model $model) {
            $verb = method_exists($model, 'isForceDeleting') && $model->isForceDeleting() ? 'deleted' : 'trashed';

            ActivityLogger::log(
                static::activityAction($verb),
                ($verb === 'trashed' ? 'Deleted ' : 'Permanently deleted ')."{$model->activityNoun()} \"{$model->activityLabelForLog()}\".",
                $model
            );
        });
    }

    protected static function activityAction(string $verb): string
    {
        return static::activitySlug().'.'.$verb;
    }

    protected static function activitySlug(): string
    {
        $short = class_basename(static::class);

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $short));
    }

    public function activityNoun(): string
    {
        return str_replace('_', ' ', static::activitySlug());
    }

    /**
     * The label as it goes into the log's description (a 255-character column). A long
     * title or name used to overflow it, so the save that triggered the log failed with
     * a 500 AFTER the record was written, and the retry created a duplicate.
     */
    public function activityLabelForLog(): string
    {
        return Str::limit($this->activityLabel(), 150, '…');
    }

    /** Override on the model for a more specific label. */
    public function activityLabel(): string
    {
        foreach (['full_name', 'name', 'title', 'label', 'receipt_no'] as $field) {
            $value = $this->activityLabelCandidate($field);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return '#'.$this->getKey();
    }

    /**
     * One candidate label field, or null if this model has nothing usable there.
     *
     * Read from the loaded attributes rather than through __get: a model may
     * legitimately define a plain method of the same name (BankAccount::label()
     * builds a string for <select> options). Eloquent's magic accessor treats an
     * unknown method as a relationship and throws when it doesn't return a
     * Relation, which turned every save of such a model into a 500 — the write
     * had already happened, so the user saw a crash page and retried into
     * duplicates. Only scalars qualify; a cast to array/object is not a label.
     */
    private function activityLabelCandidate(string $field): ?string
    {
        $value = $this->attributes[$field] ?? null;

        // An accessor-defined label (either Eloquent style) is still legitimate,
        // and going through getAttributeValue() for it never reaches the
        // relationship path that throws.
        if ($value === null && ($this->hasGetMutator($field) || $this->hasAttributeMutator($field))) {
            $value = $this->getAttributeValue($field);
        }

        return is_scalar($value) ? (string) $value : null;
    }

    public function activityLogs()
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }
}
