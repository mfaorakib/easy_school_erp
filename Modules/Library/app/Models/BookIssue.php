<?php

namespace Modules\Library\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class BookIssue extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'book_id', 'library_member_id', 'issue_date', 'due_date',
        'return_date', 'fine', 'is_returned', 'issued_by',
        'fine_collected', 'fine_collected_at',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'return_date' => 'date',
        'fine' => 'decimal:2',
        'is_returned' => 'boolean',
        'fine_collected' => 'boolean',
        'fine_collected_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A loan that is still out holds one copy off the shelf. Moving it to the trash puts
        // the copy back; restoring it takes the copy again (and is refused if none is free).
        static::restoring(function (BookIssue $issue) {
            if ($issue->is_returned) {
                return;
            }

            $book = Book::withTrashed()->find($issue->book_id);
            $member = LibraryMember::withTrashed()->find($issue->library_member_id);

            if (! $book || $book->trashed() || ! $member || $member->trashed()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_loan_gone')]);
            }
            if ($book->available < 1) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_no_copy', ['title' => $book->title])]);
            }
            if (static::query()->where('book_id', $book->id)->where('library_member_id', $member->id)
                ->where('is_returned', false)->whereKeyNot($issue->getKey())->exists()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_already_holding')]);
            }
        });

        static::deleted(function (BookIssue $issue) {
            if (! $issue->is_returned && ! $issue->isForceDeleting()) {
                Book::withTrashed()->whereKey($issue->book_id)->increment('available');
            }
        });

        static::restored(function (BookIssue $issue) {
            if (! $issue->is_returned) {
                Book::withTrashed()->whereKey($issue->book_id)->decrement('available');
            }
        });
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(LibraryMember::class, 'library_member_id')->withTrashed();
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function activityLabel(): string
    {
        return ($this->book?->title ?? '#'.$this->book_id).' → '.($this->member?->displayLabel() ?? '#'.$this->library_member_id);
    }
}
