<?php

namespace Modules\Lesson\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\HumanResource\Models\Staff;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lesson extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = [
        'class_id', 'section_id', 'subject_id', 'teacher_id', 'title',
        'description', 'lesson_date', 'academic_year_id', 'created_by',
    ];

    protected $casts = ['lesson_date' => 'date'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'teacher_id');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(LessonTopic::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Completion percentage from its topics (0 when it has none). Uses the `topics_count` /
     * `completed_count` columns when the query loaded them, so a list of lessons does not run
     * two queries per row.
     */
    public function progress(): int
    {
        $total = $this->getAttribute('topics_count') ?? $this->topics()->count();
        if ($total === 0) {
            return 0;
        }

        $done = $this->getAttribute('completed_count') ?? $this->topics()->where('is_complete', true)->count();

        return (int) round($done / $total * 100);
    }
}
