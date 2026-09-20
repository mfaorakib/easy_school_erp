<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Examination\Services\ExamRoutineService;
use Modules\GuardianPortal\Services\GuardianPortalService;

/**
 * The exam routine as a guardian or student sees it.
 *
 * Like every specific-student screen in this portal, the student id in the URL
 * is checked with assertOwnsChild() before anything is read, so one family
 * cannot see another's timetable by editing the URL.
 */
class PortalExamController extends Controller
{
    public function __construct(
        private readonly GuardianPortalService $portal,
        private readonly ExamRoutineService $routine,
    ) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));

        $exams = $this->routine->examsForStudent($student);

        // Default to the most recent exam that has a routine, so the page opens
        // on something useful rather than an empty picker.
        $examId = $request->integer('exam_id') ?: (int) ($exams->first()->id ?? 0);

        // Only an exam this student's class actually sits: a guessed id must not
        // surface another class's timetable.
        if ($examId && ! $exams->contains('id', $examId)) {
            abort(404);
        }

        return view('guardianportal::exams', [
            'student'  => $student,
            'exams'    => $exams,
            'examId'   => $examId,
            'schedule' => $examId ? $this->routine->forStudent($student, $examId) : collect(),
        ]);
    }
}
