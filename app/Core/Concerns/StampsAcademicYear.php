<?php

namespace App\Core\Concerns;

use App\Core\Scopes\AcademicYearScope;
use App\Core\Support\Context;
use Modules\Foundation\Models\AcademicYear;

/**
 * For models that RECORD which academic year they belong to, but must stay
 * visible in every year.
 *
 * The sibling trait BelongsToAcademicYear also filters reads to the active
 * year, which is right for things a school genuinely restarts each session —
 * classes, exams, fee structures. It is wrong for the ledger: a bank account
 * is a real account at a real bank and does not cease to exist on 1 January,
 * and money spent last session still left the account. Under the filtering
 * scope, switching the active year emptied the bank/head/transaction lists,
 * showed a zero bank balance on the dashboard, and left Payroll with no bank
 * to pay salaries from — while bankBalance() kept adding the full lifetime
 * opening_balance to a single year's movements, overstating the account by
 * everything spent in earlier years.
 *
 * academic_year_id is still stamped on create, so "which session did this
 * belong to" is preserved for audit; year-by-year reporting is done by
 * transaction_date range (see AccountingService::summary()), which is how the
 * accounting reports already worked.
 *
 * Requires an `academic_year_id` column on the table.
 */
trait StampsAcademicYear
{
    public static function bootStampsAcademicYear(): void
    {
        static::creating(function ($model) {
            if (empty($model->academic_year_id)) {
                $model->academic_year_id = Context::academicYearId();
            }
        });
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * Kept so callers written against BelongsToAcademicYear keep working —
     * there is no active-year filter here, so this is already the default.
     */
    public function scopeAllYears($query)
    {
        return $query->withoutGlobalScope(AcademicYearScope::class);
    }
}
