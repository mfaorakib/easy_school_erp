<?php

namespace Modules\QuestionBank\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;

class QbQuestion extends Model
{
    use LogsActivity, SoftDeletes;

    public const TYPE_MCQ = 'mcq';

    public const TYPE_TRUE_FALSE = 'true_false';

    public const TYPE_THEORY = 'theory';

    protected $fillable = [
        'qb_chapter_id', 'class_id', 'subject_id', 'type', 'question_text', 'answer_text',
        'marks', 'difficulty', 'source', 'is_approved', 'qb_pdf_upload_id', 'created_by',
    ];

    protected $casts = [
        'marks' => 'integer',
        'is_approved' => 'boolean',
    ];

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(QbChapter::class, 'qb_chapter_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QbQuestionOption::class)->orderBy('position');
    }

    public function pdfUpload(): BelongsTo
    {
        return $this->belongsTo(QbPdfUpload::class, 'qb_pdf_upload_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPendingReview(): bool
    {
        return $this->source === 'ai' && ! $this->is_approved;
    }
}
