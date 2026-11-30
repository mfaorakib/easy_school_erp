<?php

namespace Modules\Builder\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A public website page composed of ordered blocks. */
class CmsPage extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['title', 'slug', 'is_home', 'is_published', 'meta_description'];

    protected $casts = [
        'is_home' => 'boolean',
        'is_published' => 'boolean',
    ];

    public function blocks(): HasMany
    {
        return $this->hasMany(CmsBlock::class, 'page_id')->orderBy('position')->orderBy('id');
    }

    public function visibleBlocks(): HasMany
    {
        return $this->blocks()->where('is_visible', true);
    }

    /**
     * The activity log keeps its description in a 255-character column. A page
     * title may be longer than what fits beside the surrounding words, and an
     * overflowing log row used to fail the whole request after the page was
     * already saved - so the label that goes into the description is bounded.
     */
    public function activityLabel(): string
    {
        return Str::limit((string) $this->title, 120);
    }

    public function scopePublished($q)
    {
        return $q->where('is_published', true);
    }
}
