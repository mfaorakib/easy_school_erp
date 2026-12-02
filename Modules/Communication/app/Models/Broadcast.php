<?php

namespace Modules\Communication\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One "Send message" run. History, not editable user data: no soft delete, no edit, no delete.
 *
 * The counts say how far it actually reached, because with push (no SMS gateway) that is never everyone:
 * `target_count` were aimed at, `recipient_count` of them have a login, `push_count` of those have a device
 * subscribed. The remainder still see the message in the bell the next time they sign in.
 */
class Broadcast extends Model
{
    protected $fillable = [
        'title', 'body', 'audience', 'audience_params', 'sent_by',
        'target_count', 'recipient_count', 'push_count', 'no_account_count',
    ];

    protected $casts = ['audience_params' => 'array'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }
}
