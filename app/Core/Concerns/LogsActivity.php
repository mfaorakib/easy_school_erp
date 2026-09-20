<?php

namespace App\Core\Concerns;

use Illuminate\Database\Eloquent\Model;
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
                "Created {$model->activityNoun()} \"{$model->activityLabel()}\".",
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
                "Updated {$model->activityNoun()} \"{$model->activityLabel()}\".",
                $model,
                ['changes' => $changes]
            );
        });

        static::deleted(function (Model $model) {
            $verb = method_exists($model, 'isForceDeleting') && $model->isForceDeleting() ? 'deleted' : 'trashed';

            ActivityLogger::log(
                static::activityAction($verb),
                ($verb === 'trashed' ? 'Deleted ' : 'Permanently deleted ')."{$model->activityNoun()} \"{$model->activityLabel()}\".",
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

    /** Override on the model for a more specific label. */
    public function activityLabel(): string
    {
        foreach (['full_name', 'name', 'title', 'label', 'receipt_no'] as $field) {
            if (! empty($this->{$field})) {
                return (string) $this->{$field};
            }
        }

        return '#'.$this->getKey();
    }

    public function activityLogs()
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }
}
