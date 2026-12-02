<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Support\PaymentChannel;

/**
 * One fee owed by one student. Money math (net payable, paid, due, fine) is
 * computed by FeeService; this model holds relations + the cached status.
 */
class FeeAssignment extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['fee_master_id', 'student_id', 'academic_year_id', 'status', 'amount_override'];

    /**
     * `amount_override` is what THIS student owes when it differs from the fee's own amount - today only
     * a balance carried forward from an earlier year. NULL = the fee's amount. FeeService::balance() is the
     * single place that reads it.
     */
    protected $casts = ['amount_override' => 'decimal:2'];

    /** A fee with payment history (even voided) stays assigned; an unassigned one comes back only while its fee still exists. */
    protected static function booted(): void
    {
        static::deleting(function (FeeAssignment $a) {
            if ($a->payments()->withTrashed()->exists()) {
                throw PaymentChannel::inUse(__('a4.assignment_has_payments'));
            }
        });
        static::restoring(function (FeeAssignment $a) {
            if (! FeeMaster::allYears()->find($a->fee_master_id)) {
                throw PaymentChannel::inUse(__('a4.assignment_restore_master'));
            }
        });
    }

    public function master(): BelongsTo
    {
        return $this->belongsTo(FeeMaster::class, 'fee_master_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function discounts(): BelongsToMany
    {
        return $this->belongsToMany(FeeDiscount::class, 'fee_assignment_discount')
            ->withPivot(['reason', 'reference_name', 'applied_by', 'applied_at'])
            ->withTimestamps();
    }

    public function intents(): HasMany
    {
        return $this->hasMany(FeePaymentIntent::class);
    }
}
