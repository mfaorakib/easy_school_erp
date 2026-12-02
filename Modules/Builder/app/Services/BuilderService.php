<?php

namespace Modules\Builder\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Builder\Models\CmsBlock;
use Modules\Builder\Models\CmsMenu;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Models\SiteSetting;
use Modules\Builder\Models\Slider;
use Modules\Builder\Models\Testimonial;
use Modules\Builder\Support\BlockData;
use Modules\Builder\Support\BlockStarter;
use Modules\Builder\Support\BlockType;

/**
 * The frontend-from-backend engine: resolves the public site's settings, pages,
 * blocks and menus for rendering, and manages page blocks for the admin builder.
 */
class BuilderService
{
    /** Where uploaded media is kept, relative to the public disk. */
    public const MEDIA_DIR = 'builder';

    /** Longest slug we generate; the column holds 255 but a URL that long is useless. */
    private const SLUG_MAX = 100;

    public function settings(): SiteSetting
    {
        return SiteSetting::current();
    }

    /** Resolve a media value: an absolute URL is used as-is, else it's a public-disk path. */
    public static function media(?string $value): ?string
    {
        if (! $value || str_contains($value, '..')) {
            return null;
        }

        return Str::startsWith($value, ['http://', 'https://', '/'])
            ? $value
            : asset('storage/'.$value);
    }

    /** Store an uploaded image on the public disk and return its path. */
    public static function storeMedia(UploadedFile $file): string
    {
        return $file->store(self::MEDIA_DIR, 'public');
    }

    /**
     * Delete a file this module stored. Only paths under builder/ are ever
     * touched, so a path typed into a field (or an external URL) can't make
     * this remove something it didn't create.
     */
    public static function deleteMedia(?string $path): void
    {
        if ($path && str_starts_with($path, self::MEDIA_DIR.'/') && ! str_contains($path, '..')) {
            Storage::disk('public')->delete($path);
        }
    }

    /** The published home page (with visible blocks), or null. */
    public function homePage(): ?CmsPage
    {
        return CmsPage::published()->where('is_home', true)->with('visibleBlocks')->first();
    }

    /** A published page by slug (with visible blocks), or null. */
    public function pageBySlug(string $slug): ?CmsPage
    {
        return CmsPage::published()->where('slug', $slug)->with('visibleBlocks')->first();
    }

    /** The root items of a menu location (header/footer) with children, or empty. */
    public function menu(string $location): Collection
    {
        $menu = CmsMenu::where('location', $location)->first();

        return $menu ? $menu->rootItems()->get() : collect();
    }

    public function activeSliders(): Collection
    {
        return Slider::active()->get();
    }

    public function activeTestimonials(): Collection
    {
        return Testimonial::active()->get();
    }

    // ------------------------------------------------------------ Block editing

    /** Append a block of a given type to a page with sane empty data. */
    public function addBlock(CmsPage $page, string $type): CmsBlock
    {
        abort_unless(BlockType::exists($type), 422, 'Unknown block type.');

        $position = (int) $page->blocks()->max('position') + 1;

        return $page->blocks()->create([
            'type' => $type,
            'position' => $position,
            'data' => BlockStarter::data($type),
            'settings' => BlockStarter::settings($type),
            'is_visible' => true,
        ]);
    }

    /**
     * Save a block's content and/or style. `null` leaves that part untouched,
     * so a request that only flips visibility can't wipe the content.
     *
     * Both parts are coerced to the block type's declared shape on the way in
     * (BlockData): unknown keys dropped, rich-text fields cleaned (including the
     * ones inside repeater rows, e.g. each Tabs panel), links checked.
     */
    public function updateBlock(CmsBlock $block, ?array $data, bool $isVisible = true, ?array $settings = null): CmsBlock
    {
        $attrs = ['is_visible' => $isVisible];

        if ($data !== null) {
            $attrs['data'] = BlockData::normalize($block->type, $data);
        }

        if ($settings !== null) {
            $attrs['settings'] = BlockData::normalizeSettings($settings);
        }

        $block->update($attrs);

        return $block;
    }

    /** Clone a block (content + style) and drop it right after the original. */
    public function duplicateBlock(CmsBlock $block): CmsBlock
    {
        $copy = $block->replicate(['created_at', 'updated_at']);
        $copy->position = $block->position + 1;

        // Push everything after the original down one slot to make room.
        $block->page->blocks()
            ->where('position', '>', $block->position)
            ->increment('position');

        $copy->save();

        return $copy;
    }

    /**
     * Persist a new order given block ids in display order.
     *
     * Ids that don't belong to this page are ignored, and any block the list
     * leaves out keeps its relative place after the listed ones, so a short or
     * stale list can never leave two blocks sharing a position.
     *
     * @param  array<int,int|string>  $orderedIds
     */
    public function reorder(CmsPage $page, array $orderedIds): void
    {
        $existing = $page->blocks()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $listed = array_values(array_intersect(array_unique(array_map('intval', $orderedIds)), $existing));
        $final = array_merge($listed, array_values(array_diff($existing, $listed)));

        DB::transaction(function () use ($final) {
            foreach ($final as $i => $id) {
                CmsBlock::whereKey($id)->update(['position' => $i + 1]);
            }
        });
    }

    /** Move a block up or down among its page's blocks. */
    public function moveBlock(CmsBlock $block, string $direction): void
    {
        $ids = $block->page->blocks()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $index = array_search($block->id, $ids, true);

        if ($index === false) {
            return;
        }

        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;

        if ($swapWith < 0 || $swapWith >= count($ids)) {
            return;
        }

        [$ids[$index], $ids[$swapWith]] = [$ids[$swapWith], $ids[$index]];

        // Renumber the whole list rather than swapping two position values:
        // blocks added or duplicated earlier can share a position, and swapping
        // equal values moves nothing.
        $this->reorder($block->page, $ids);
    }

    /**
     * A URL-safe slug from a title. Latin text is transliterated to plain ASCII ("Café" ->
     * "cafe"), but a title in another script keeps its own letters: Str::slug() turned a
     * Bengali title into a lossy romanisation ("আমাদের সম্পর্কে" -> "amader-smprke") that
     * nobody could recognise or type. Letters, combining marks (Bengali vowel signs) and
     * digits stay; everything else becomes one hyphen.
     */
    public static function slugify(string $title): string
    {
        $title = trim($title);

        // Anything outside Latin / punctuation / digits means the title is in another script.
        if (preg_match('/[^\p{Latin}\p{Common}\p{Inherited}]/u', $title) !== 1) {
            return trim(Str::slug($title), '-');
        }

        $s = mb_strtolower($title, 'UTF-8');
        $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $s) ?? $s; // zero-width characters
        $s = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $s) ?? $s;

        return trim($s, '-');
    }

    /**
     * A URL-safe slug that no page - including a deleted one - already holds.
     *
     * Deleted pages are soft-deleted, but the unique index still covers their
     * rows, so they have to be counted or re-creating a page with a deleted
     * page's title fails at the database.
     */
    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = rtrim(mb_substr(self::slugify($title), 0, self::SLUG_MAX), '-') ?: 'page';
        $slug = $base;
        $i = 2;

        while (CmsPage::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** Enforce a single home page: unset is_home on all others. */
    public function markHome(CmsPage $page): void
    {
        CmsPage::where('id', '!=', $page->id)->where('is_home', true)->update(['is_home' => false]);
        $page->update(['is_home' => true]);
    }
}
