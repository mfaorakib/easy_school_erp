<?php

namespace Modules\Biometric\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BiometricLog extends Model
{
    protected $fillable = [
        'biometric_device_id', 'device_user_id', 'punch_time', 'verify_mode',
        'punch_type', 'enrollable_type', 'enrollable_id', 'attendance_written_at',
    ];

    protected $casts = [
        'punch_time'             => 'datetime',
        'attendance_written_at'  => 'datetime',
        'verify_mode'            => 'integer',
        'punch_type'             => 'integer',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'biometric_device_id');
    }

    public function enrollable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isMapped(): bool
    {
        return $this->enrollable_type !== null;
    }
}
