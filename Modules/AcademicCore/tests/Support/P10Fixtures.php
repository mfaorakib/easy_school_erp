<?php

namespace Modules\AcademicCore\Tests\Support;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\Mark;
use Modules\Fees\Tests\Support\FeesFixtures;

/**
 * Builders for the siblings / early-warning / timeline tests: real rows through the real services,
 * never seeders. Needs Tests\TestCase (classAndSection(), actingAsRole()).
 */
trait P10Fixtures
{
    use FeesFixtures;

    /** A child of the family identified by $mobile (the same mobile = the same guardian = siblings). */
    protected function child(string $name, string $mobile = '01711000099', array $over = []): Student
    {
        return app(StudentAdmissionService::class)->admit(
            ['first_name' => $name, 'guardian_name' => 'Parent of '.$mobile, 'guardian_mobile' => $mobile] + $over + $this->classAndSection()
        );
    }

    /**
     * One daily attendance mark per char, OLDEST first, the last char being yesterday.
     * P present, A absent, L late, F half day, H holiday.
     */
    protected function attend(Student $student, string $pattern): void
    {
        $record = $student->liveRecord()->firstOrFail();
        $n = strlen($pattern);

        foreach (str_split($pattern) as $i => $status) {
            StudentAttendance::query()->create([
                'student_id' => $student->id,
                'class_id' => $record->class_id,
                'section_id' => $record->section_id,
                'academic_year_id' => Context::academicYearId(),
                'date' => today()->subDays($n - $i)->toDateString(),
                'status' => $status,
            ]);
        }
    }

    /** An exam with one scheduled paper per subject name (pass mark 40/100) and the student's marks in each. */
    protected function sitExam(Student $student, string $examName, array $marksBySubject, ?bool $isPass = null): Exam
    {
        $record = $student->liveRecord()->firstOrFail();
        $exam = Exam::query()->create(['name' => $examName, 'is_active' => true]);
        $failed = 0;

        foreach ($marksBySubject as $subjectName => $obtained) {
            $subject = Subject::query()->firstOrCreate(['name' => $subjectName], ['type' => 'theory', 'is_active' => true]);
            ExamSchedule::query()->create([
                'exam_id' => $exam->id, 'class_id' => $record->class_id, 'section_id' => $record->section_id,
                'subject_id' => $subject->id, 'full_mark' => 100, 'pass_mark' => 40,
            ]);
            Mark::query()->create([
                'exam_id' => $exam->id, 'student_id' => $student->id, 'subject_id' => $subject->id,
                'class_id' => $record->class_id, 'section_id' => $record->section_id,
                'marks_obtained' => $obtained, 'is_absent' => false,
            ]);
            $failed += $obtained < 40 ? 1 : 0;
        }

        ExamResult::query()->create([
            'exam_id' => $exam->id, 'student_id' => $student->id,
            'class_id' => $record->class_id, 'section_id' => $record->section_id,
            'total_marks' => array_sum($marksBySubject), 'total_full_mark' => 100 * count($marksBySubject),
            'gpa' => $failed ? 0 : 4, 'grade' => $failed ? 'F' : 'A', 'is_pass' => $isPass ?? ($failed === 0),
        ]);

        return $exam;
    }

    /** Rendering a partial outside a request has no $errors bag (the web middleware shares it): give it an empty one. */
    protected function shareErrors(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
    }

    /** @return array<string,array> code => flag, for readable assertions */
    protected function flagsByCode(Student $student, bool $includeFees = true): array
    {
        return collect(app(\Modules\AcademicCore\Services\StudentRiskService::class)->flagsFor($student, $includeFees))->keyBy('code')->all();
    }

    /** Queries run by $fn, not counting the ones whose SQL matches $ignore (a regex) — e.g. the admin shell's sidebar. */
    protected function queriesExcept(string $ignore, callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $count = collect(DB::getQueryLog())->filter(fn ($q) => ! preg_match($ignore, $q['query']))->count();
        DB::disableQueryLog();

        return $count;
    }

    protected function queries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
