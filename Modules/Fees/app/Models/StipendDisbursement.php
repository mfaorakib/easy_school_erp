<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Fees\Services\StipendService;

/** One instalment actually paid against a stipend award. */
class StipendDisbursement extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'stipend_award_id', 'amount', 'paid_on', 'period', 'method', 'reference', 'note', 'paid_by', 'idempotency_key', 'void_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_on' => 'date',
    ];

    /** A disbursement is money paid out: trashing it (a void) takes its auto-posted expense out of the books, Restore puts it back. */
    protected static function booted(): void
    {
        static::deleted(function (StipendDisbursement $d) {
            if (! $d->isForceDeleting()) {
                app(StipendService::class)->onVoided($d);
            }
        });
        static::restoring(fn (StipendDisbursement $d) => app(StipendService::class)->assertRestorable($d));
        static::restored(function (StipendDisbursement $d) {
            $d->forceFill(['void_reason' => null])->saveQuietly();
            app(StipendService::class)->onRestored($d);
        });
    }

    public function award(): BelongsTo
    {
        return $this->belongsTo(StipendAward::class, 'stipend_award_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
