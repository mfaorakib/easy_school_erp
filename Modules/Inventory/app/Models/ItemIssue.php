<?php

namespace Modules\Inventory\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class ItemIssue extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'item_id', 'item_store_id', 'issued_to', 'quantity',
        'issue_date', 'return_date', 'is_returned', 'note', 'issued_by',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'return_date' => 'date',
        'is_returned' => 'boolean',
    ];

    protected static function booted(): void
    {
        // An issue that is still out counts against stock; restoring it must not push stock below zero.
        static::restoring(function (ItemIssue $issue) {
            $item = Item::withTrashed()->find($issue->item_id);
            if (! $item || $item->trashed()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_item_trashed')]);
            }
            if (! $issue->is_returned && (int) $issue->quantity > $item->stock) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_not_enough_stock', ['need' => $issue->quantity, 'stock' => $item->stock])]);
            }
        });
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(ItemStore::class, 'item_store_id')->withTrashed();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function issuedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_to');
    }

    public function activityLabel(): string
    {
        return ($this->item?->name ?? '#'.$this->item_id).' → '.($this->issuedTo?->name ?? '#'.$this->issued_to);
    }
}
