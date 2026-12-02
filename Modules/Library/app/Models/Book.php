<?php

namespace Modules\Library\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Book extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'title', 'author', 'publisher', 'isbn', 'book_category_id',
        'rack', 'quantity', 'available', 'price', 'is_active',
    ];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        // An ISBN is unique among live books; bringing one back from the trash must not
        // create a second title with an ISBN that has since been entered again.
        static::restoring(function (Book $book) {
            if (filled($book->isbn) && static::query()->where('isbn', $book->isbn)->whereKeyNot($book->getKey())->exists()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_isbn_taken', ['isbn' => $book->isbn])]);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BookCategory::class, 'book_category_id')->withTrashed();
    }

    /** Every loan of this title (open and returned). */
    public function issues(): HasMany
    {
        return $this->hasMany(BookIssue::class);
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
