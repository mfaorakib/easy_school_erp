<?php

namespace Modules\QuestionBank\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QbLicense extends Model
{
    use SoftDeletes;

    protected $fillable = ['feature_key', 'is_active', 'expires_at', 'note'];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'date',
    ];
}
