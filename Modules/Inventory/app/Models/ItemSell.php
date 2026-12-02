<?php

namespace Modules\Inventory\Models;

use App\Core\Concerns\LogsActivity;
use Modules\Inventory\Models\Concerns\SyncsLedgerEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class ItemSell extends Model
{
    use LogsActivity, SoftDeletes, SyncsLedgerEntry;

    protected $fillable = [
        'item_id', 'item_store_id', 'sold_to', 'buyer_name', 'buyer_contact',
        'quantity', 'returned_quantity', 'unit_price', 'sold_on', 'note', 'sold_by', 'voucher_no',
    ];

    protected $casts = ['sold_on' => 'date', 'unit_price' => 'decimal:2'];

    public static function ledgerSource(): string
    {
        return 'inventory_sell';
    }

    protected static function booted(): void
    {
        // Restoring a sale takes its (net) quantity back out of stock, so it needs that stock.
        static::restoring(function (ItemSell $sell) {
            $item = Item::withTrashed()->find($sell->item_id);
            if (! $item || $item->trashed()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_item_trashed')]);
            }
            if ($sell->net_quantity > $item->stock) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_not_enough_stock', ['need' => $sell->net_quantity, 'stock' => $item->stock])]);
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

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function soldTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_to');
    }

    /** However the buyer was recorded — a system user, or a free-text walk-in name. */
    public function buyerLabel(): string
    {
        return $this->soldTo?->name ?? $this->buyer_name ?? '—';
    }

    /** Net quantity still with the buyer after any returns. */
    public function getNetQuantityAttribute(): int
    {
        return (int) $this->quantity - (int) $this->returned_quantity;
    }

    public function activityLabel(): string
    {
        return ($this->item?->name ?? '#'.$this->item_id).' — '.$this->buyerLabel();
    }
}
