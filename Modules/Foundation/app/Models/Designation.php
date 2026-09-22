<?php

namespace Modules\Foundation\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Designation extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['title', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
