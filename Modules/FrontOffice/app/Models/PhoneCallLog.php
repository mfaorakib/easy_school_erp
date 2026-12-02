<?php

namespace Modules\FrontOffice\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A phone call log entry. Year-scoped. */
class PhoneCallLog extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const TYPE_INCOMING = 'incoming';

    public const TYPE_OUTGOING = 'outgoing';

    protected $fillable = [
        'name', 'phone', 'call_type', 'call_date', 'call_duration',
        'description', 'next_follow_up_date', 'note', 'academic_year_id',
    ];

    protected $casts = [
        'call_date' => 'date',
        'next_follow_up_date' => 'date',
    ];

    /**
     * The duration is stored as whole minutes; entries made before it became a number
     * may still hold free text, which is shown as it was typed.
     */
    public function durationMinutes(): ?int
    {
        return ctype_digit((string) $this->call_duration) ? (int) $this->call_duration : null;
    }

    public function durationLabel(): string
    {
        $minutes = $this->durationMinutes();

        return $minutes !== null ? $minutes.' '.__('a8.min') : (string) ($this->call_duration ?: '—');
    }
}
