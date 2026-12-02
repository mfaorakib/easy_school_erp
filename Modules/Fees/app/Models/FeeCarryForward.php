<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;

/**
 * A student's unpaid balance from `from_year_id`, carried into `academic_year_id`.
 *
 * The money itself lives on `fee_assignment_id` - a real fee in the new year (see
 * FeeService::carryForwardUnpaid) - so it is collected, receipted and chased like any other. `amount` is
 * what was carried at the time; `paid` is only the legacy figure from before that link existed.
 */
class FeeCarryForward extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['student_id', 'fee_assignment_id', 'amount', 'paid', 'from_year_id', 'academic_year_id', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'paid' => 'decimal:2'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(FeeAssignment::class, 'fee_assignment_id');
    }
}
