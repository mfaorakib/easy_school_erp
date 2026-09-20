<?php

namespace Modules\QuestionBank\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** The one design configuration for printed question papers. */
class QbPaperTemplate extends Model
{
    use LogsActivity;

    protected $fillable = [
        'logo_path', 'accent_color', 'font_family', 'columns',
        'footer_note', 'show_watermark', 'watermark_text',
    ];

    protected $casts = [
        'columns'        => 'integer',
        'show_watermark' => 'boolean',
    ];

    /** The one settings row, created with defaults on first access. */
    public static function current(): self
    {
        return static::firstOrCreate(['id' => 1]);
    }

    /** Skip the logo path in the change diff — only note that the design was edited. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['logo_path']);
    }
}
