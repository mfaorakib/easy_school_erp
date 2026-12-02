<?php

namespace Modules\Asset\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\HumanResource\Models\Staff;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * Straight-line depreciation, computed on the fly (not posted to Accounting
 * as journal entries — this is a register/book-value view only, a
 * deliberately smaller scope than a full GL-integrated fixed-asset module).
 */
class Asset extends Model
{
    use LogsActivity, SoftDeletes;

    public const STATUS_IN_USE = 'in_use';

    public const STATUS_UNDER_REPAIR = 'under_repair';

    public const STATUS_DISPOSED = 'disposed';

    protected $fillable = [
        'asset_code', 'name', 'asset_category_id', 'asset_location_id', 'assigned_to',
        'purchase_date', 'purchase_cost', 'salvage_value', 'useful_life_years',
        'supplier', 'status', 'disposed_at', 'disposal_reason', 'notes', 'created_by',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'disposed_at' => 'date',
        'purchase_cost' => 'decimal:2',
        'salvage_value' => 'decimal:2',
        'useful_life_years' => 'integer',
    ];

    protected static function booted(): void
    {
        // Names are unique among live assets; bringing one back from the trash must not
        // create a second asset with a name that has since been registered again.
        static::restoring(function (Asset $asset) {
            if (static::query()->where('name', $asset->name)->whereKeyNot($asset->getKey())->exists()) {
                throw ValidationException::withMessages(['restore' => __('a7.restore_name_taken', ['name' => $asset->name])]);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(AssetLocation::class, 'asset_location_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDisposed(): bool
    {
        return $this->status === self::STATUS_DISPOSED;
    }

    /** Straight-line annual depreciation: (cost - salvage) / useful life. */
    public function annualDepreciation(): float
    {
        if ($this->useful_life_years <= 0) {
            return 0.0;
        }

        return round(((float) $this->purchase_cost - (float) $this->salvage_value) / $this->useful_life_years, 2);
    }

    /** Full months elapsed since purchase, capped to the useful life (in months). */
    private function depreciableMonthsElapsed(): int
    {
        $end = $this->isDisposed() && $this->disposed_at ? $this->disposed_at : Carbon::now();
        $months = (int) $this->purchase_date->diffInMonths($end);

        return max(0, min($months, $this->useful_life_years * 12));
    }

    public function accumulatedDepreciation(): float
    {
        $monthly = $this->annualDepreciation() / 12;

        return round($monthly * $this->depreciableMonthsElapsed(), 2);
    }

    public function currentBookValue(): float
    {
        $value = (float) $this->purchase_cost - $this->accumulatedDepreciation();

        return round(max($value, (float) $this->salvage_value), 2);
    }
}
