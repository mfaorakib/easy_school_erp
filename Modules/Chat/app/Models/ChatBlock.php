<?php

namespace Modules\Chat\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One user blocking another. */
class ChatBlock extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['blocker_id', 'blocked_id'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }

    public function activityLabel(): string
    {
        return ($this->blocker?->name ?? '#'.$this->blocker_id).' blocked '.($this->blocked?->name ?? '#'.$this->blocked_id);
    }
}
