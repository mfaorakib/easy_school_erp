<?php

namespace Modules\QuestionBank\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Illuminate\Database\Eloquent\SoftDeletes;

class QbPdfUpload extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'class_id', 'subject_id', 'qb_chapter_id', 'file_path', 'original_filename',
        'question_type', 'requested_count', 'difficulty', 'status', 'error_message', 'created_by',
    ];

    protected $casts = [
        'requested_count' => 'integer',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(QbChapter::class, 'qb_chapter_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QbQuestion::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The failure reason in plain words (never the raw parser / API message). */
    public function friendlyError(): string
    {
        return \Modules\QuestionBank\Support\AiErrors::friendly($this->error_message);
    }

    /**
     * Is this upload waiting on something that is not happening?
     *   not_started - still 'pending' minutes after upload: the queue worker is not running
     *   stuck       - 'processing' for far longer than the job is allowed to run
     * Null for everything else (including a sync queue, where the job already ran inline).
     */
    public function stalledReason(): ?string
    {
        if (config('queue.default') === 'sync' || $this->trashed()) {
            return null;
        }

        if ($this->status === 'pending' && $this->created_at && $this->created_at->lt(now()->subMinutes(2))) {
            return 'not_started';
        }

        if ($this->status === 'processing' && $this->updated_at && $this->updated_at->lt(now()->subMinutes(8))) {
            return 'stuck';
        }

        return null;
    }
}
