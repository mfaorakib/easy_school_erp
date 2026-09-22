<?php

namespace Modules\QuestionBank\Models;

use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;

class QbPaper extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'exam_date', 'class_id', 'subject_id', 'total_marks', 'duration_minutes', 'instructions', 'created_by'];

    protected $casts = [
        'exam_date' => 'date',
        'total_marks' => 'integer',
        'duration_minutes' => 'integer',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(QbQuestion::class, 'qb_paper_questions')
            ->withPivot('position', 'marks_override')
            ->orderBy('qb_paper_questions.position');
    }

    /** Marks for a question WITHIN this paper — the override if set, else the question's own marks. */
    public function marksFor(QbQuestion $question): int
    {
        return $question->pivot->marks_override ?? $question->marks;
    }
}
