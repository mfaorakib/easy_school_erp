<?php

namespace Modules\Transport\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;

/** A student's route + vehicle assignment for the active academic year. */
class StudentTransport extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['student_id', 'transport_route_id', 'vehicle_id', 'academic_year_id'];

    public function student(): BelongsTo
    {
        // withTrashed(): a route, vehicle or student that was later moved to the trash must
        // not blank out the row of the student who is still assigned to it.
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'transport_route_id')->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function activityLabel(): string
    {
        return ($this->student?->full_name ?? '#'.$this->student_id).' — '.($this->route?->name ?? '#'.$this->transport_route_id);
    }
}
