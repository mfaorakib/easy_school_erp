<?php

namespace Modules\Foundation\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    use LogsActivity;

    protected $fillable = ['module', 'label', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];
}
