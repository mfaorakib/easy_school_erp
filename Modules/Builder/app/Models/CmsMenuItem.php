<?php

namespace Modules\Builder\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\Builder\Support\SafeUrl;

/** A single menu entry. Resolves to a CMS page or an explicit url. */
class CmsMenuItem extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['menu_id', 'label', 'url', 'page_id', 'parent_id', 'position', 'open_new_tab'];

    protected $casts = ['open_new_tab' => 'boolean'];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(CmsMenu::class, 'menu_id');
    }

    /** The linked page, as long as it still exists (a deleted page resolves to null). */
    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id');
    }

    /** The linked page even if it has been deleted - for the admin screen to explain a dead link. */
    public function pageAny(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id')->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /** Bounded: see CmsPage::activityLabel(). */
    public function activityLabel(): string
    {
        return Str::limit((string) $this->label, 120);
    }

    /** The linked page, only when visitors can actually open it. */
    private function livePage(): ?CmsPage
    {
        $page = $this->page;

        return $page && $page->is_published ? $page : null;
    }

    /**
     * Whether this entry leads anywhere. A page link whose page is a draft or
     * has been deleted would be a dead end (404, or a "#" that does nothing),
     * so the public site leaves the entry out rather than print it; a
     * script-capable url (javascript:, data:) is treated the same way.
     */
    public function isLinkable(): bool
    {
        return $this->livePage() !== null || SafeUrl::isSafe($this->url);
    }

    /** The resolved href: the linked page's public URL, else the url if it is safe, else '#'. */
    public function href(): string
    {
        $page = $this->livePage();

        if ($page) {
            return $page->is_home ? url('/') : url('/p/'.$page->slug);
        }

        return SafeUrl::sanitize($this->url, '#');
    }

    /** For the admin screen: why this entry currently shows nothing on the site, or null if it is fine. */
    public function problem(): ?string
    {
        if ($this->page_id) {
            $page = $this->pageAny;

            if (! $page || $page->trashed()) {
                return 'The linked page was deleted';
            }

            if (! $page->is_published) {
                return 'The linked page is a draft';
            }
        }

        if (! $this->isLinkable()) {
            return 'No usable link';
        }

        return null;
    }
}
