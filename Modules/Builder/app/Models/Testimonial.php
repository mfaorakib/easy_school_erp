<?php

namespace Modules\Builder\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A testimonial / review shown on the public site. */
class Testimonial extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'designation', 'organization', 'photo_path', 'quote', 'rating', 'position', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    /** Bounded: see CmsPage::activityLabel(). */
    public function activityLabel(): string
    {
        return Str::limit((string) $this->name, 120);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('position')->orderBy('id');
    }
}
