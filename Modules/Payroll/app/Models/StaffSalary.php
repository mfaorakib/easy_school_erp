<?php

namespace Modules\Payroll\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\HumanResource\Models\Staff;

/** Assigns a salary template to a staff member. */
class StaffSalary extends Model
{
    use BelongsToAcademicYear, SoftDeletes, LogsActivity;

    protected $fillable = ['staff_id', 'salary_template_id', 'academic_year_id'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SalaryTemplate::class, 'salary_template_id');
    }

    public function activityLabel(): string
    {
        return ($this->staff?->full_name ?? '#'.$this->staff_id).' — '.($this->template?->name ?? '#'.$this->salary_template_id);
    }
}
