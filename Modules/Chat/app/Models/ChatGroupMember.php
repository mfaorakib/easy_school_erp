<?php

namespace Modules\Chat\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Membership of a user in a chat group. */
class ChatGroupMember extends Model
{
    use LogsActivity;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    protected $fillable = ['group_id', 'user_id', 'role', 'last_read_at'];

    protected $casts = ['last_read_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(ChatGroup::class, 'group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function activityLabel(): string
    {
        return ($this->user?->name ?? '#'.$this->user_id).' in '.($this->group?->name ?? '#'.$this->group_id);
    }

    /** last_read_at ticks on every message view — never worth diffing. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['last_read_at']);
    }
}
