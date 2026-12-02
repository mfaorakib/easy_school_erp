<?php

namespace Modules\Biometric\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BiometricEnrollment extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['biometric_device_id', 'device_user_id', 'enrollable_type', 'enrollable_id'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'biometric_device_id');
    }

    public function enrollable(): MorphTo
    {
        return $this->morphTo();
    }

    public function activityLabel(): string
    {
        return ($this->enrollable?->full_name ?? $this->enrollable?->name ?? '#'.$this->enrollable_id).' — '.($this->device?->name ?? '#'.$this->biometric_device_id);
    }
}
