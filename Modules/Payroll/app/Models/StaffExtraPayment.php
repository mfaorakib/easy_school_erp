<?php

namespace Modules\Payroll\Models;

use App\Core\Concerns\LogsActivity;
use App\Core\Concerns\StampsAcademicYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Models\BankAccount;
use Modules\HumanResource\Models\Staff;

/**
 * Money a staff member earns on top of their salary (exam guard duty, a proxy class, checking notebooks,
 * an extra class, overtime, a bonus). Either paid on its own, or rolled into the payslip of its month:
 *
 *   pending -> in_payslip -> paid          (cancelled from pending / in_payslip)
 *   pending -> paid                        ("pay now")
 *
 * One row per (source_type, source_id) for good — the same duty can never be paid twice. Visible in every
 * academic year (a month's pay does not care which session it falls in).
 */
class StaffExtraPayment extends Model
{
    use LogsActivity, SoftDeletes, StampsAcademicYear;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PAYSLIP = 'in_payslip';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_IN_PAYSLIP, self::STATUS_PAID, self::STATUS_CANCELLED];

    public const KIND_EXAM_DUTY = 'exam_duty';

    public const KIND_PROXY_CLASS = 'proxy_class';

    public const KIND_NOTEBOOK_CHECK = 'notebook_check';

    public const KIND_EXTRA_CLASS = 'extra_class';

    public const KIND_OVERTIME = 'overtime';

    public const KIND_BONUS = 'bonus';

    public const KIND_OTHER = 'other';

    public const KINDS = [
        self::KIND_EXAM_DUTY, self::KIND_PROXY_CLASS, self::KIND_NOTEBOOK_CHECK,
        self::KIND_EXTRA_CLASS, self::KIND_OVERTIME, self::KIND_BONUS, self::KIND_OTHER,
    ];

    /** The kinds an admin types in by hand (the rest are raised from a duty / proxy class / notebook check, though they can be added by hand too). */
    public const MANUAL_KINDS = self::KINDS;

    protected $fillable = [
        'staff_id', 'pay_date', 'kind', 'description', 'quantity', 'rate', 'amount',
        'amount_overridden', 'override_reason', 'source_type', 'source_id', 'status', 'payslip_id',
        'paid_on', 'method', 'bank_account_id', 'cancel_reason', 'flag_note', 'recorded_by', 'academic_year_id',
    ];

    protected $casts = [
        'pay_date' => 'date',
        'paid_on' => 'date',
        'quantity' => 'decimal:2',
        'rate' => 'decimal:2',
        'amount' => 'decimal:2',
        'amount_overridden' => 'boolean',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class)->withTrashed();
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** The duty / proxy class / notebook check this was raised from (null for a hand-made entry). */
    public function source(): MorphTo
    {
        return $this->morphTo('source');
    }

    // ----------------------------------------------------------------- state

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** Editable only while nothing has been done with it. */
    public function isEditable(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    // ---------------------------------------------------------------- scopes

    public function scopeForStaff($q, int $staffId)
    {
        return $q->where('staff_id', $staffId);
    }

    /** Dated between two days, both ends included; either end may be null (open). */
    public function scopeBetween($q, $from = null, $to = null)
    {
        return $q->when($from, fn ($q) => $q->whereDate('pay_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('pay_date', '<=', $to));
    }

    public function scopePending($q)
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    public function scopeOfKind($q, string $kind)
    {
        return $q->where('kind', $kind);
    }

    public function activityLabel(): string
    {
        return ($this->staff?->full_name ?? '#'.$this->staff_id).' — '.$this->kind.' '.number_format((float) $this->amount, 2);
    }
}
