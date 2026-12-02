<?php

namespace Modules\Examination\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Student;

/**
 * One student's registration for one public board examination sitting.
 *
 * Deliberately NOT year-scoped by the global AcademicYearScope: a board
 * registration is looked up by its own exam_year (an SSC 2026 candidate is
 * still an SSC 2026 candidate after the school rolls over to 2027), and hiding
 * last year's candidates behind the active year would break exactly the
 * historical lookups a board module exists for.
 */
class BoardRegistration extends Model
{
    use LogsActivity, SoftDeletes;

    /** The sittings a Bangladeshi school registers candidates for. */
    public const EXAM_TYPES = ['SSC', 'JSC', 'HSC', 'Dakhil', 'Alim', 'Vocational'];

    /** The class numbers each sitting is taken from (SSC is registered in class 9 and sat in class 10). */
    public const SITTING_LEVELS = [
        'JSC' => [8],
        'SSC' => [9, 10],
        'Dakhil' => [9, 10],
        'HSC' => [11, 12],
        'Alim' => [11, 12],
        'Vocational' => [9, 10, 11, 12],
    ];

    public const STATUSES = ['pending', 'registered', 'appeared', 'passed', 'failed'];

    protected $fillable = [
        'student_id', 'academic_year_id', 'exam_type', 'exam_year', 'board',
        'registration_no', 'board_roll', 'group_name', 'session',
        'centre_name', 'centre_code', 'status', 'note', 'created_by',
    ];

    protected $casts = [
        'exam_year' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForSitting($q, string $examType, int $examYear)
    {
        return $q->where('exam_type', $examType)->where('exam_year', $examYear);
    }
}
