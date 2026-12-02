<?php

namespace Modules\Payroll\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A resolved earning/deduction line captured on a payslip. */
class PayslipItem extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['payslip_id', 'name', 'type', 'amount', 'extra_kind'];

    protected $casts = ['amount' => 'decimal:2'];

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
