<?php

namespace Modules\Communication\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person a broadcast was addressed to, with the exact words they received. */
class BroadcastRecipient extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['broadcast_id', 'user_id', 'student_id', 'title', 'body', 'has_push'];

    protected $casts = ['has_push' => 'boolean'];

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
