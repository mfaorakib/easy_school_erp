<?php

namespace Modules\Transport\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransportRoute extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'fare', 'start_point', 'end_point', 'note', 'is_active'];

    protected $casts = ['fare' => 'decimal:2', 'is_active' => 'boolean'];

    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'route_vehicle');
    }

    /** Students on this route in the active academic year. */
    public function studentTransports(): HasMany
    {
        return $this->hasMany(StudentTransport::class, 'transport_route_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function activityLabel(): string
    {
        return (string) $this->name;
    }
}
