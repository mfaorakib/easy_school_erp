<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The one design configuration for the fee payment receipt. */
class FeeReceiptTemplate extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'logo_path', 'accent_color', 'font_family',
        'footer_note', 'signature_label', 'show_signature_line',
    ];

    protected $casts = ['show_signature_line' => 'boolean'];

    public const DEFAULT_ACCENT = '#0f766e';

    /**
     * The accent colour, always a plain hex value. It is printed straight into the
     * receipt's CSS, so anything else (a stored `red;}` from before the form checked
     * it) falls back to the default instead of reaching the stylesheet (QA RC-1).
     */
    public function accent(): string
    {
        $c = (string) $this->accent_color;

        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $c) === 1 ? $c : self::DEFAULT_ACCENT;
    }

    /**
     * The one settings row, created with defaults on first access. (Not firstOrCreate(['id' => 1]): `id` is not
     * fillable, so that created a NEW row on every call whenever the table's id counter had moved past 1 — the
     * saved design was then never found again, e.g. after a test rollback or a restored backup.)
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::create([])->fresh();
    }

    /** Skip the logo path in the change diff — only note that the design was edited. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['logo_path']);
    }
}
