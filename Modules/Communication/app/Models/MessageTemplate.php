<?php

namespace Modules\Communication\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Reusable wording for "Send message". Soft-deleted like every user-data record. */
class MessageTemplate extends Model
{
    use LogsActivity, SoftDeletes;

    public const CATEGORIES = ['general', 'fee', 'attendance', 'exam', 'notice'];

    protected $fillable = ['name', 'category', 'title', 'body', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
