<?php

namespace Modules\Behaviour\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BehaviourType extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['title', 'point', 'is_active'];

    protected $casts = ['point' => 'decimal:2', 'is_active' => 'boolean'];

    public function records(): HasMany
    {
        return $this->hasMany(BehaviourRecord::class, 'behaviour_type_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
