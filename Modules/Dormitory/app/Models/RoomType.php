<?php

namespace Modules\Dormitory\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RoomType extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function rooms(): HasMany
    {
        return $this->hasMany(DormitoryRoom::class, 'room_type_id');
    }
}
