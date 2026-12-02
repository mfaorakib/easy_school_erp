<?php

namespace Modules\Biometric\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BiometricDevice extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'location', 'ip_address', 'port', 'comm_key', 'sync_interval_minutes', 'is_active',
        'last_synced_at', 'last_sync_status', 'last_sync_message',
    ];

    protected $casts = [
        'port' => 'integer',
        'comm_key' => 'integer',
        'sync_interval_minutes' => 'integer',
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function isDueForSync(): bool
    {
        return ! $this->last_synced_at || $this->last_synced_at->addMinutes($this->sync_interval_minutes)->isPast();
    }

    protected $hidden = ['comm_key'];

    public function enrollments(): HasMany
    {
        return $this->hasMany(BiometricEnrollment::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BiometricLog::class);
    }
}
