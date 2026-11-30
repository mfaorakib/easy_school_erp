<?php

namespace Modules\Builder\Models;

use Illuminate\Database\Eloquent\Model;

/** Single-row site/branding settings. Use SiteSetting::current(). */
class SiteSetting extends Model
{
    protected $guarded = ['id'];

    /**
     * The one settings row, created with defaults on first access.
     *
     * Looks for "the first row" rather than for id 1: `id` is guarded, so
     * `firstOrCreate(['id' => 1])` could never actually create id 1 - it only
     * worked because the first insert into an empty table happens to get 1.
     * Anywhere that is not true (a table whose counter has moved on) it created
     * a new default row on every call and never found it again.
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::create([]);
    }
}
