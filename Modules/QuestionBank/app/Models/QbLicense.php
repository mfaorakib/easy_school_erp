<?php

namespace Modules\QuestionBank\Models;

use Illuminate\Database\Eloquent\Model;

class QbLicense extends Model
{
    protected $fillable = ['feature_key', 'is_active', 'expires_at', 'note'];

    protected $casts = [
        'is_active'  => 'boolean',
        'expires_at' => 'date',
    ];
}
