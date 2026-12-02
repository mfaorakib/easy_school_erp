<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Support\PaymentChannel;

/** One student's entitlement under one stipend programme for one year. */
class StipendAward extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'stipend_program_id', 'student_id', 'academic_year_id', 'amount', 'awarded_on',
        'payee_name', 'payee_account', 'payee_method', 'status', 'note', 'awarded_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'awarded_on' => 'date',
    ];

    /** An award only comes back from the trash while its programme still exists. */
    protected static function booted(): void
    {
        static::restoring(function (StipendAward $a) {
            if (! StipendProgram::find($a->stipend_program_id)) {
                throw PaymentChannel::inUse(__('a4.award_restore_program'));
            }
        });
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(StipendProgram::class, 'stipend_program_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function disbursements(): HasMany
    {
        return $this->hasMany(StipendDisbursement::class, 'stipend_award_id');
    }

    public function awarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    /**
     * The per-instalment amount for this student: their own override if set,
     * otherwise the programme's default. Kept here so every caller (the pay
     * screen, the report, the portal) reads the same number.
     */
    public function instalmentAmount(): float
    {
        return (float) ($this->amount ?? $this->program?->default_amount ?? 0);
    }

    /** Total actually paid out so far under this award. */
    public function paidTotal(): float
    {
        return round((float) $this->disbursements()->sum('amount'), 2);
    }

    public function scopeActive($q)
    {
        return $q->where('status', self::STATUS_ACTIVE);
    }
}
