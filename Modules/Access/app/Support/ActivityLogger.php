<?php

namespace Modules\Access\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Modules\Access\Models\ActivityLog;

/**
 * Records a sensitive admin action into the audit trail (see docs/business-logic
 * for which actions are covered). Deliberately scoped to security- and
 * money-relevant events, not a general request logger.
 */
class ActivityLogger
{
    public static function log(string $action, string $description, ?Model $subject = null, array $properties = []): ActivityLog
    {
        $user = Auth::user();

        return ActivityLog::create([
            'causer_id'    => $user?->id,
            'causer_name'  => $user?->name,
            'action'       => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id'   => $subject?->getKey(),
            'description'  => $description,
            'properties'   => $properties,
            'ip_address'   => request()->ip(),
        ]);
    }
}
