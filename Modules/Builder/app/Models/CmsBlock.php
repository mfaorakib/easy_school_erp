<?php

namespace Modules\Builder\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Builder\Services\BuilderService;
use Modules\Builder\Support\BlockData;

/** A typed content section. `data` holds content fields; `settings` holds style. */
class CmsBlock extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['page_id', 'type', 'position', 'data', 'settings', 'is_visible'];

    protected $casts = [
        'data' => 'array',
        'settings' => 'array',
        'is_visible' => 'boolean',
    ];

    /** @var array{key:string,value:array}|null */
    private ?array $contentCache = null;

    /** @var array{key:string,value:array}|null */
    private ?array $styleCache = null;

    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id');
    }

    /**
     * The content fields, coerced to the shape this block type declares.
     *
     * The JSON column can hold anything (an old row, a hand edit, a request that
     * predates a validation rule), and the templates print it. Reading it
     * through BlockData means a value that is an array where text belongs, a
     * javascript: link, or an unclean rich-text body is neutralised here once,
     * instead of every template having to defend itself. Memoised per instance
     * because a template calls get() many times.
     *
     * @return array<string,mixed>
     */
    public function content(): array
    {
        $key = $this->type.'|'.serialize($this->attributes['data'] ?? null);

        if ($this->contentCache === null || $this->contentCache['key'] !== $key) {
            $this->contentCache = ['key' => $key, 'value' => BlockData::normalize((string) $this->type, $this->data)];
        }

        return $this->contentCache['value'];
    }

    /** @return array<string,mixed> */
    public function styleSettings(): array
    {
        $key = serialize($this->attributes['settings'] ?? null);

        if ($this->styleCache === null || $this->styleCache['key'] !== $key) {
            $this->styleCache = ['key' => $key, 'value' => BlockData::normalizeSettings($this->settings)];
        }

        return $this->styleCache['value'];
    }

    /** Read a content field with a fallback. */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->content(), $key, $default);
    }

    /** Read a style setting with a fallback. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->styleSettings(), $key, $default);
    }

    /**
     * Resolve this section's presentation for the public renderer: a wrapper
     * class list, an inline style string, the inner container width class,
     * alignment and an optional anchor id.
     *
     * Every value comes from the allow-listed settings (fixed choices, hex
     * colours, a restricted image reference), so nothing here can add its own
     * CSS or markup to the page.
     *
     * @return array{classes:string, style:string, width:string, align:string, anchor:?string}
     */
    public function sectionStyle(): array
    {
        $s = $this->styleSettings();

        $bgType = $s['bg_type'] ?? 'none';
        $padY = $s['pad_y'] ?? 'lg';
        $width = $s['width'] ?? 'boxed';
        $align = $s['align'] ?? 'left';
        $theme = $s['text_theme'] ?? 'auto';

        $classes = ['cms-section', 'pad-'.$padY, 'align-'.$align];
        $styles = [];

        if ($bgType === 'color') {
            $styles[] = 'background:'.(($s['bg_color'] ?? '') ?: '#ffffff');
        } elseif ($bgType === 'gradient') {
            $c1 = ($s['bg_color'] ?? '') ?: 'var(--primary)';
            $c2 = ($s['bg_color2'] ?? '') ?: 'var(--secondary)';
            $styles[] = "background:linear-gradient(135deg,{$c1},{$c2})";
        } elseif ($bgType === 'image' && ! empty($s['bg_image'])) {
            $url = BuilderService::media($s['bg_image']);

            if ($url) {
                $styles[] = "background-image:url('{$url}')";
                $classes[] = 'has-bg-image';
                $styles[] = '--overlay:'.(isset($s['overlay']) ? (float) $s['overlay'] : 0.45);
            }
        }

        if (! empty($s['text_color'])) {
            // A custom color wins outright - exposed as a CSS variable so only
            // typography rules that opt in (via var(--section-text, fallback))
            // are affected; buttons/badges/eyebrows keep their brand colors.
            $styles[] = '--section-text:'.$s['text_color'];
        } elseif ($theme === 'light' || (($bgType === 'gradient' || $bgType === 'image') && $theme === 'auto')) {
            // Light (white) text by default over gradient / image backgrounds.
            $classes[] = 'on-dark';
        } elseif ($theme === 'dark') {
            $classes[] = 'on-light';
        }

        if (! empty($s['soft'])) {
            $classes[] = 'is-soft';
        }

        return [
            'classes' => implode(' ', $classes),
            'style' => implode(';', $styles),
            'width' => $width,
            'align' => $align,
            'anchor' => $s['anchor'] ?? null,
        ];
    }

    public function activityLabel(): string
    {
        return $this->type.' block on page #'.$this->page_id;
    }

    /** Skip the large content/style JSON in the change diff - only note that a block was edited. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['data', 'settings']);
    }
}
