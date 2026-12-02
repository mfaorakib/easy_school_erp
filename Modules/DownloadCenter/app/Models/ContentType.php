<?php

namespace Modules\DownloadCenter\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentType extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function contents(): HasMany
    {
        return $this->hasMany(DownloadContent::class, 'content_type_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
