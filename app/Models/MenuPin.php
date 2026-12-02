<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One page a user pinned to the top of their menu. See App\Support\MenuPins. */
class MenuPin extends Model
{
    protected $fillable = ['user_id', 'pin_key', 'position'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
