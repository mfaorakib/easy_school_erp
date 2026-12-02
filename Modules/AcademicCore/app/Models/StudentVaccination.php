<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** One vaccine dose given to a student, with the date the next dose is due. */
class StudentVaccination extends Model
{
    use CareRecord;

    protected $fillable = ['student_id', 'vaccine', 'dose_no', 'given_on', 'next_due_on', 'notes', 'recorded_by'];

    protected $casts = ['given_on' => 'date', 'next_due_on' => 'date', 'dose_no' => 'integer'];

    public function careLoggableColumns(): array
    {
        return ['vaccine', 'dose_no', 'given_on', 'next_due_on'];
    }

    public function careLabel(): string
    {
        return $this->vaccine.($this->dose_no ? ' #'.$this->dose_no : '');
    }

    /** The next dose is due today or already overdue. */
    public function isDue(): bool
    {
        return $this->next_due_on !== null && $this->next_due_on->lte(today());
    }
}
