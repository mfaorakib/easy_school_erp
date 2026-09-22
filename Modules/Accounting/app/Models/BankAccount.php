<?php

namespace Modules\Accounting\Models;

use App\Core\Concerns\StampsAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A bank/cash account. Current balance is derived, never stored.
 *
 * Not year-scoped: a real bank account outlives the school session, and its
 * balance is its whole history. See StampsAcademicYear.
 */
class BankAccount extends Model
{
    use StampsAcademicYear, SoftDeletes, LogsActivity;

    protected $fillable = [
        'bank_name', 'account_name', 'account_number', 'account_type',
        'opening_balance', 'note', 'is_active', 'academic_year_id',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'is_active'       => 'boolean',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(AccountTransaction::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** A readable label for selects. */
    public function label(): string
    {
        return trim($this->bank_name.($this->account_number ? ' — '.$this->account_number : ''));
    }

    /**
     * The activity log's own label. Needed explicitly because this table has
     * no `name`/`title` column, so the generic fallback could only print the
     * primary key. It must NOT be called label() — that is a plain method
     * here, not an attribute (see LogsActivity::activityLabelCandidate()).
     */
    public function activityLabel(): string
    {
        return $this->label() ?: '#'.$this->getKey();
    }
}
