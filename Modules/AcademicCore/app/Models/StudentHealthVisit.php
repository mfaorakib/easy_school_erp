<?php

namespace Modules\AcademicCore\Models;

use App\Core\Concerns\StampsAcademicYear;
use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** A visit to the school nurse / sick room: complaint, what was done, was the child sent home. */
class StudentHealthVisit extends Model
{
    use CareRecord, StampsAcademicYear;

    protected $fillable = [
        'student_id', 'academic_year_id', 'visited_on', 'visit_time', 'complaint', 'action_taken',
        'sent_home', 'guardian_informed', 'recorded_by',
    ];

    protected $casts = ['visited_on' => 'date', 'sent_home' => 'boolean', 'guardian_informed' => 'boolean'];

    public function careLoggableColumns(): array
    {
        return ['visited_on', 'sent_home', 'guardian_informed'];
    }

    public function careLabel(): string
    {
        return __('p9.health_visit').' ('.($this->visited_on?->toDateString() ?? '').')';
    }
}
