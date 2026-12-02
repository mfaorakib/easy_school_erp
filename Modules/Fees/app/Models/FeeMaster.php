<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\Fees\Services\FeeRules;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\PaymentChannel;

class FeeMaster extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = [
        'fee_group_id', 'fee_type_id', 'class_id', 'amount', 'due_date',
        'fine_type', 'fine_value', 'academic_year_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fine_value' => 'decimal:2',
        'due_date' => 'date',
    ];

    /** @var array<int, \Illuminate\Support\Carbon|null> when each master being restored was trashed (so only the assignments trashed WITH it come back) */
    private static array $restoreFrom = [];

    /**
     * A fee definition drags its assignments with it. Money already collected must
     * keep its fee, so a fee with payments (even voided ones) cannot be deleted;
     * the assignments go to the trash with it and come back on Restore — which is
     * refused if the group/type is gone or an identical fee was defined meanwhile.
     */
    protected static function booted(): void
    {
        static::deleting(function (FeeMaster $m) {
            if ($m->isForceDeleting()) {
                return;
            }
            $paid = FeePayment::withTrashed()->whereIn(
                'fee_assignment_id',
                FeeAssignment::allYears()->withTrashed()->where('fee_master_id', $m->id)->select('id')
            )->exists();

            if ($paid) {
                throw PaymentChannel::inUse(__('a4.master_has_payments'));
            }
        });
        static::deleted(function (FeeMaster $m) {
            if (! $m->isForceDeleting()) {
                FeeAssignment::allYears()->where('fee_master_id', $m->id)->get()->each->delete();
            }
        });
        static::restoring(function (FeeMaster $m) {
            if (! FeeGroup::allYears()->find($m->fee_group_id) || ! FeeType::allYears()->find($m->fee_type_id)) {
                throw PaymentChannel::inUse(__('a4.master_restore_parents'));
            }
            if ($m->duplicates()->exists()) {
                throw PaymentChannel::inUse(__('a4.master_restore_duplicate'));
            }
            self::$restoreFrom[$m->id] = $m->deleted_at;
        });
        static::restored(function (FeeMaster $m) {
            $since = self::$restoreFrom[$m->id] ?? null;
            unset(self::$restoreFrom[$m->id]);

            FeeAssignment::allYears()->onlyTrashed()->where('fee_master_id', $m->id)
                ->when($since, fn ($q) => $q->where('deleted_at', '>=', $since->copy()->subSeconds(10)))
                ->get()->each->restore();
        });
    }

    /**
     * Fees an admin may hand out to a class. The shared "Previous dues" fee that carry-forward creates is
     * left out: it is filled student by student (each with their own amount), and assigning it to a class
     * would only create rows owing 0.
     */
    public function scopeAssignable($query)
    {
        return $query->whereDoesntHave('type', fn ($t) => $t->where('code', 'like', FeeService::CARRY_TYPE_PREFIX.'%'));
    }

    /** Other fee definitions with the same group + type + class (trashed ones included — Restore must not recreate a duplicate). */
    public function duplicates(): \Illuminate\Database\Eloquent\Builder
    {
        return static::allYears()->withTrashed()
            ->where('fee_group_id', $this->fee_group_id)
            ->where('fee_type_id', $this->fee_type_id)
            ->when($this->class_id !== null, fn ($q) => $q->where('class_id', $this->class_id), fn ($q) => $q->whereNull('class_id'))
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->id));
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(FeeGroup::class, 'fee_group_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(FeeType::class, 'fee_type_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(FeeAssignment::class);
    }

    /**
     * Automatic late fine due on a given date if unpaid and past due (0 if not overdue).
     *
     * 0 whenever the school has the "Automatic late fines" switch off (Fees → Fee rules, off by default):
     * the late-fine setting stays saved on the fee, it is just not charged. A fine on a specific student is
     * a StudentFine, not this.
     */
    public function fineFor(\DateTimeInterface $on): float
    {
        if ($this->fine_type === 'none' || ! $this->due_date || $on <= $this->due_date) {
            return 0.0;
        }

        if (! app(FeeRules::class)->autoLateFine()) {
            return 0.0;
        }

        return $this->fine_type === 'percentage'
            ? round((float) $this->amount * (float) $this->fine_value / 100, 2)
            : (float) $this->fine_value;
    }
}
