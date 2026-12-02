<?php

namespace Modules\FrontOffice\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\HumanResource\Models\Staff;

/** A logged complaint. Year-scoped. */
class Complaint extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'complaint_type_id', 'complainant_name', 'phone', 'source', 'complaint_date',
        'description', 'action_taken', 'assigned_to', 'status', 'attachment_path', 'academic_year_id',
    ];

    protected $casts = ['complaint_date' => 'date'];

    /** The authorised route that streams the attachment (never a /storage URL). */
    public function attachmentUrl(): ?string
    {
        return filled($this->attachment_path) ? route('frontoffice.complaints.attachment', $this) : null;
    }

    public function attachmentName(): string
    {
        return PrivateFile::nameFor($this->complainant_name, $this->attachment_path, 'complaint');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ComplaintType::class, 'complaint_type_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_to');
    }

    public function activityLabel(): string
    {
        return "{$this->complainant_name} — {$this->complaint_date?->toDateString()}";
    }
}
