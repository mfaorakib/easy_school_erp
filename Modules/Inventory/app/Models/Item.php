<?php

namespace Modules\Inventory\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Item extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'item_category_id', 'unit', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        // Names are unique among live items; bringing one back from the trash must not
        // create a second item with a name that has since been re-used.
        static::restoring(function (Item $item) {
            if (static::query()->where('name', $item->name)->whereKeyNot($item->getKey())->exists()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_name_taken', ['name' => $item->name])]);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id')->withTrashed();
    }

    public function receives(): HasMany
    {
        return $this->hasMany(ItemReceive::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ItemIssue::class);
    }

    public function sells(): HasMany
    {
        return $this->hasMany(ItemSell::class);
    }

    /**
     * Derived stock = received (net of supplier returns) − issued-and-not-returned − sold (net of buyer returns).
     *
     * Each of those five figures is its own SUM, so reading ->stock costs 5
     * queries. That is fine for one item and ruinous in a list: the issue /
     * receive / sell screens render it for every active item in a dropdown,
     * which made a 500-item catalogue 2,500 queries per page view.
     *
     * So prefer values already loaded by withStockSums() (below) and only
     * fall back to querying when they are absent — every existing caller
     * keeps working untouched, and list screens get it for free.
     */
    public function getStockAttribute(): int
    {
        if ($this->stockSumsLoaded()) {
            return (int) $this->getAttribute('receives_sum_quantity')
                - (int) $this->getAttribute('receives_sum_returned_quantity')
                - (int) $this->getAttribute('open_issues_sum_quantity')
                - (int) $this->getAttribute('sells_sum_quantity')
                + (int) $this->getAttribute('sells_sum_returned_quantity');
        }

        $received = (int) $this->receives()->sum('quantity') - (int) $this->receives()->sum('returned_quantity');
        $issued = (int) $this->issues()->where('is_returned', false)->sum('quantity');
        $sold = (int) $this->sells()->sum('quantity') - (int) $this->sells()->sum('returned_quantity');

        return $received - $issued - $sold;
    }

    /**
     * Load every figure ->stock needs in one pass, as aggregate columns on the
     * query itself. Five extra sub-selects for the whole result set, instead
     * of five queries per row.
     */
    public function scopeWithStockSums($query)
    {
        return $query->withSum('receives as receives_sum_quantity', 'quantity')
            ->withSum('receives as receives_sum_returned_quantity', 'returned_quantity')
            ->withSum(['issues as open_issues_sum_quantity' => fn ($q) => $q->where('is_returned', false)], 'quantity')
            ->withSum('sells as sells_sum_quantity', 'quantity')
            ->withSum('sells as sells_sum_returned_quantity', 'returned_quantity');
    }

    private function stockSumsLoaded(): bool
    {
        return array_key_exists('receives_sum_quantity', $this->attributes)
            && array_key_exists('open_issues_sum_quantity', $this->attributes)
            && array_key_exists('sells_sum_quantity', $this->attributes);
    }
}
