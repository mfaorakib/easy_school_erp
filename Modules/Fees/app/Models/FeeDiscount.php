<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeeDiscount extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'code', 'amount_type', 'amount', 'is_active', 'academic_year_id'];

    protected $casts = ['amount' => 'decimal:2', 'is_active' => 'boolean'];

    /** The fee assignments this discount is currently applied to. */
    public function assignments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(FeeAssignment::class, 'fee_assignment_discount')
            ->withPivot(['reason', 'reference_name', 'applied_by', 'applied_at'])
            ->withTimestamps();
    }

    /** Resolve this discount against a base amount. */
    public function resolve(float $base): float
    {
        return $this->amount_type === 'percentage'
            ? round($base * ((float) $this->amount) / 100, 2)
            : (float) $this->amount;
    }
}
