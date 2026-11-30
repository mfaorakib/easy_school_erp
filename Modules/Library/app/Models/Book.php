<?php

namespace Modules\Library\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Book extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'title', 'author', 'publisher', 'isbn', 'book_category_id',
        'rack', 'quantity', 'available', 'price', 'is_active',
    ];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BookCategory::class, 'book_category_id');
    }

    /** Copies of this book that are out on loan right now. */
    public function openIssues(): HasMany
    {
        return $this->hasMany(BookIssue::class)->where('is_returned', false);
    }

    public function scopeAvailable($q)
    {
        return $q->where('available', '>', 0);
    }
}
