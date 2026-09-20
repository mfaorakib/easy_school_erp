<?php

namespace Modules\QuestionBank\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;

class QbPdfUpload extends Model
{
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
}
