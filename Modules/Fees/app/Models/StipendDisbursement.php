<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One instalment actually paid against a stipend award. */
class StipendDisbursement extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'stipend_award_id', 'amount', 'paid_on', 'period', 'method', 'reference', 'note', 'paid_by',
    ];

    protected $casts = [
        'amount'  => 'decimal:2',
        'paid_on' => 'date',
    ];

    public function award(): BelongsTo
    {
        return $this->belongsTo(StipendAward::class, 'stipend_award_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
