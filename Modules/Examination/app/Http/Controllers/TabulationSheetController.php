<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Examination\Services\ExamResultService;

/**
 * The class-wide tabulation sheet: every student x every subject, for
 * record-keeping/board submission. Same browser-print rationale as
 * ProgressReportController — see documents::print.layout.
 */
class TabulationSheetController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.results.view'),
        ];
    }

    public function __construct(private readonly ExamResultService $service) {}

    public function index(Request $request)
    {
        $examId    = $request->integer('exam_id') ?: null;
        $classId   = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        return view('examination::tabulation-sheet.index', [
            'exams'     => Exam::active()->orderBy('name')->get(),
            'classes'   => SchoolClass::active()->orderBy('name')->get(),
            'sections'  => Section::active()->orderBy('name')->get(),
            'examId'    => $examId,
            'classId'   => $classId,
            'sectionId' => $sectionId,
        ]);
    }

    public function show(Exam $exam, int $classId, int $sectionId)
    {
        $sheet = $this->service->tabulationSheet($exam->id, $classId, $sectionId);

        return view('examination::tabulation-sheet.show', [
            'exam'      => $exam,
            'classId'   => $classId,
            'sectionId' => $sectionId,
            'schoolClass' => SchoolClass::find($classId),
            'section'   => Section::find($sectionId),
            'sheet'     => $sheet,
        ]);
    }
}
