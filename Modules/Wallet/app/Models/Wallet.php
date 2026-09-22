<?php

namespace Modules\Wallet\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Wallet extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['user_id', 'balance', 'is_active'];

    protected $casts = ['balance' => 'decimal:2', 'is_active' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function activityLabel(): string
    {
        return $this->user?->name ?? '#'.$this->user_id;
    }
}
