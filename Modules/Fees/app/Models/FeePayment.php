<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\PaymentChannel;

class FeePayment extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'fee_assignment_id', 'receipt_no', 'amount', 'fine', 'discount', 'refunded_amount', 'paid_on',
        'method', 'reference', 'note', 'received_by', 'idempotency_key', 'void_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fine' => 'decimal:2',
        'discount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'paid_on' => 'date',
    ];

    /**
     * A payment is money: deleting one is a VOID, never a silent removal. These events
     * keep the ledger and the books in step with the trash on every path (the row
     * button, a bulk action, Restore) — the fee is owed again and the income leaves
     * the accounts when it is voided; both come back on Restore (refused if the fee
     * would then be overpaid). A refunded payment is never voided.
     */
    protected static function booted(): void
    {
        static::deleting(function (FeePayment $p) {
            if (! $p->isForceDeleting() && (float) $p->refunded_amount > 0) {
                throw PaymentChannel::inUse(__('a4.void_refunded'));
            }
        });
        static::deleted(function (FeePayment $p) {
            if (! $p->isForceDeleting()) {
                app(FeeService::class)->onPaymentVoided($p);
            }
        });
        static::restoring(fn (FeePayment $p) => app(FeeService::class)->assertPaymentRestorable($p));
        static::restored(function (FeePayment $p) {
            $p->forceFill(['void_reason' => null])->saveQuietly();
            app(FeeService::class)->onPaymentRestored($p);
        });
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(FeeAssignment::class, 'fee_assignment_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** How much of this payment (amount + fine) hasn't been refunded yet. */
    public function refundableAmount(): float
    {
        return max(0, round((float) $this->amount + (float) $this->fine - (float) $this->refunded_amount, 2));
    }

    public function isFullyRefunded(): bool
    {
        return $this->refundableAmount() <= 0;
    }

    public function activityLabel(): string
    {
        $student = $this->assignment?->student?->full_name;

        return "Receipt {$this->receipt_no}".($student ? " — {$student}" : '')." ({$this->amount})";
    }
}
