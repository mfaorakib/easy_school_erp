<?php

namespace Modules\Alumni\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AcademicCore\Models\Student;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A former-student record. Optionally linked back to the original `students`
 * row (`student_id`, nullable) for alumni who came up through this school's
 * own admissions — but every field is also stored directly on this table so
 * an alumnus predating the system, or with no student record at all, can
 * still be registered standalone.
 */
class Alumnus extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'alumni';

    protected $fillable = [
        'student_id', 'name', 'email', 'phone', 'photo', 'address',
        'passing_year', 'last_class', 'current_occupation', 'current_organization',
        'facebook_url', 'linkedin_url', 'bio', 'is_active', 'created_by',
    ];

    protected $casts = [
        'passing_year' => 'integer',
        'is_active' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
