<?php

namespace Modules\Examination\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;

class ExamResult extends Model
{
    use BelongsToAcademicYear, SoftDeletes, LogsActivity;

    protected $fillable = [
        'exam_id', 'student_id', 'class_id', 'section_id',
        'total_marks', 'total_full_mark', 'gpa', 'grade', 'is_pass', 'position', 'academic_year_id',
    ];

    protected $casts = [
        'total_marks'     => 'decimal:2',
        'total_full_mark' => 'decimal:2',
        'gpa'             => 'decimal:2',
        'is_pass'         => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /*
     * The class/section the student sat THIS exam in, captured on the result
     * row itself. A report card must keep showing that placement for good:
     * reading it back off the student's current enrollment breaks the moment
     * they are promoted (their old enrollment stops being "live"), which is
     * precisely when last year's report cards get printed.
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function activityLabel(): string
    {
        return trim(($this->student?->full_name ?? '#'.$this->student_id).' — '.($this->exam?->name ?? '#'.$this->exam_id));
    }
}
