<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Services\ExamResultService;

/**
 * The per-student report card (subject-wise marks/grade, overall result,
 * attendance, position) — a print-friendly page rendered by the browser
 * (not server-side PDF), same rationale as Fee Receipt/Question Paper: real
 * text shaping for Bangla names/subjects. See documents::print.layout.
 */
class ProgressReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.results.view'),
        ];
    }

    public function __construct(private readonly ExamResultService $service) {}

    public function show(Exam $exam, ExamResult $result)
    {
        abort_unless($result->exam_id === $exam->id, 404);

        $report = $this->service->progressReport($exam->id, $result->student_id);
        abort_if(! $report, 404);

        $student = $result->student;
        abort_if(! $student, 404);

        // The roll is only on the enrollment, so look up the one for this
        // exam's own class/section/year. withTrashed() keeps reprints working
        // after an enrollment is archived; null simply prints as '—'.
        $record = StudentRecord::withTrashed()
            ->where('student_id', $result->student_id)
            ->where('class_id', $result->class_id)
            ->where('section_id', $result->section_id)
            ->where('academic_year_id', $result->academic_year_id)
            ->first();

        return view('examination::progress-report.show', [
            'exam'      => $exam,
            'student'   => $student,
            'record'    => $record,
            'report'    => $report,
        ]);
    }
}
