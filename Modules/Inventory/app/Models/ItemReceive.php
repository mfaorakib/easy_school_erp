<?php

namespace Modules\Inventory\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Inventory\Models\Concerns\SyncsLedgerEntry;

class ItemReceive extends Model
{
    use LogsActivity, SoftDeletes, SyncsLedgerEntry;

    protected $fillable = [
        'item_id', 'item_store_id', 'supplier_id', 'quantity', 'returned_quantity',
        'unit_price', 'received_on', 'note', 'received_by', 'voucher_no',
    ];

    protected $casts = ['received_on' => 'date', 'unit_price' => 'decimal:2'];

    public static function ledgerSource(): string
    {
        return 'inventory_receive';
    }

    /** Net quantity still held after any returns to the supplier. */
    public function getNetQuantityAttribute(): int
    {
        return (int) $this->quantity - (int) $this->returned_quantity;
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(ItemStore::class, 'item_store_id')->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function activityLabel(): string
    {
        return ($this->item?->name ?? '#'.$this->item_id).' (Voucher '.$this->voucher_no.')';
    }
}
