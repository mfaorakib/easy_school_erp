<?php

namespace Modules\AcademicCore\Models;

use App\Core\Concerns\StampsAcademicYear;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AcademicCore\Models\Concerns\CareRecord;
use Modules\Documents\Models\DocumentGenerationLog;

/** A club, sport, competition, award or other co-curricular activity of one student. */
class StudentActivity extends Model
{
    use CareRecord, StampsAcademicYear;

    public const KINDS = ['club', 'sport', 'competition', 'cultural', 'award', 'volunteering', 'other'];

    public const LEVELS = ['school', 'upazila', 'district', 'division', 'national', 'international'];

    protected $fillable = [
        'student_id', 'academic_year_id', 'kind', 'title', 'level', 'position', 'activity_date', 'end_date',
        'organiser', 'notes', 'certificate_log_id', 'recorded_by',
    ];

    protected $casts = ['activity_date' => 'date', 'end_date' => 'date'];

    public function careLoggableColumns(): array
    {
        return ['kind', 'title', 'level', 'position', 'activity_date', 'end_date'];
    }

    public function careLabel(): string
    {
        return $this->title;
    }

    public function isAward(): bool
    {
        return $this->kind === 'award';
    }

    /** The certificate batch (Documents) this award was issued in, if any. */
    public function certificateLog(): BelongsTo
    {
        return $this->belongsTo(DocumentGenerationLog::class, 'certificate_log_id');
    }
}
