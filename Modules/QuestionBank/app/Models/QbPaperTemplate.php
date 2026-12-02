<?php

namespace Modules\QuestionBank\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The one design configuration for printed question papers. */
class QbPaperTemplate extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'logo_path', 'accent_color', 'font_family', 'columns',
        'footer_note', 'show_watermark', 'watermark_text',
    ];

    protected $casts = [
        'columns' => 'integer',
        'show_watermark' => 'boolean',
    ];

    /**
     * The one settings row, created with defaults on first access.
     *
     * Not firstOrCreate(['id' => 1]): `id` is not fillable, so that silently
     * inserted a row with the NEXT auto-increment id and then never found it
     * again unless that happened to be 1 - every call on a table whose counter
     * had moved on (a restored backup, a deleted row) minted a fresh row. The
     * refresh() loads the column defaults into the new row, which a bare
     * create() leaves null.
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::create([])->refresh();
    }

    /** Skip the logo path in the change diff — only note that the design was edited. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['logo_path']);
    }
}
