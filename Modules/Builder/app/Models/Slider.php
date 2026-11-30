<?php

namespace Modules\Builder\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A home hero/carousel slide. */
class Slider extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'title', 'subtitle', 'image_path', 'link_url', 'link_label', 'position', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    /** Bounded: see CmsPage::activityLabel(). */
    public function activityLabel(): string
    {
        return Str::limit((string) ($this->title ?: $this->subtitle ?: '#'.$this->getKey()), 120);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('position')->orderBy('id');
    }
}
