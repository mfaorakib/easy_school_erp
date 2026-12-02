<?php

namespace Modules\Transport\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'vehicle_no', 'model', 'driver_name', 'driver_phone',
        'driver_license', 'capacity', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(TransportRoute::class, 'route_vehicle');
    }

    /** Students seated on this vehicle in the active academic year. */
    public function studentTransports(): HasMany
    {
        return $this->hasMany(StudentTransport::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function activityLabel(): string
    {
        return (string) $this->vehicle_no;
    }
}
