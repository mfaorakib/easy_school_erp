<?php

namespace Modules\AcademicCore\Models;

use App\Core\Concerns\StampsAcademicYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** A parent meeting / counselling session / review about one student, with action items and a follow-up date. */
class StudentMeeting extends Model
{
    use CareRecord, StampsAcademicYear;

    public const KINDS = ['parent_meeting', 'counselling', 'disciplinary', 'academic_review', 'other'];

    protected $fillable = [
        'student_id', 'academic_year_id', 'meeting_on', 'kind', 'attendees', 'summary', 'action_items',
        'follow_up_on', 'follow_up_done', 'follow_up_notified_at', 'is_confidential', 'recorded_by',
    ];

    protected $casts = [
        'meeting_on' => 'date',
        'follow_up_on' => 'date',
        'follow_up_done' => 'boolean',
        'follow_up_notified_at' => 'datetime',
        'is_confidential' => 'boolean',
    ];

    public function careLoggableColumns(): array
    {
        // Never the summary or the action items: those are what "confidential" protects.
        return ['meeting_on', 'kind', 'follow_up_on', 'follow_up_done', 'is_confidential'];
    }

    public function careLabel(): string
    {
        return __('p9.kind_'.$this->kind).' ('.($this->meeting_on?->toDateString() ?? '').')';
    }

    /** Whether this user may read a confidential note at all. */
    public static function canSeeConfidential(?User $user): bool
    {
        return (bool) $user?->can('studentcare.confidential');
    }

    /**
     * The meetings this user may read: a confidential one is invisible (not merely masked)
     * to anyone without `studentcare.confidential` - in lists, searches, exports and counts.
     */
    public function scopeVisibleTo(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        return self::canSeeConfidential($user) ? $query : $query->where($query->getModel()->qualifyColumn('is_confidential'), false);
    }

    /** A follow-up that has fallen due (today or earlier) and has not been marked done. */
    public function scopeFollowUpDue(Builder $query): Builder
    {
        $m = $query->getModel();

        return $query->whereNotNull($m->qualifyColumn('follow_up_on'))
            ->where($m->qualifyColumn('follow_up_done'), false)
            ->whereDate($m->qualifyColumn('follow_up_on'), '<=', today());
    }

    public function isFollowUpDue(): bool
    {
        return ! $this->follow_up_done && $this->follow_up_on !== null && $this->follow_up_on->lte(today());
    }
}
