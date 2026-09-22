<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Examination\Models\ExamResult;
use Modules\Foundation\Models\AcademicYear;
use Modules\GuardianPortal\Services\GuardianPortalService;

/**
 * Published exam results for one child — GPA, grade, pass/fail per exam.
 * Gated the same way as every other specific-student screen in this portal:
 * assertOwnsChild() first, so one family can't see another's results by
 * editing the URL.
 *
 * Results are read through allYears() with an explicit year filter, the same
 * way the staff-side student profile does it. ExamResult carries a global
 * active-year scope, so a plain query here silently dropped every result from
 * an earlier session: the moment the school moved on to the next year, a
 * family's own past marksheets vanished from the portal while staff could
 * still see them. The picker defaults to the student's latest session and
 * offers "all", and — like the staff page — it never touches
 * Context::academicYearId(), so one parent browsing an old session cannot
 * change what anyone else sees.
 */
class PortalResultController extends Controller
{
    public function __construct(private readonly GuardianPortalService $portal) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));

        // Only the sessions this student actually has results in — a parent
        // has no use for a year the child was not enrolled for.
        $yearIds = ExamResult::allYears()
            ->where('student_id', $student->id)
            ->distinct()
            ->pluck('academic_year_id')
            ->filter();

        $academicYears = AcademicYear::whereIn('id', $yearIds)
            ->orderByDesc('start_date')
            ->get();

        $requested = $request->query('year');
        $showAll = $requested === 'all';

        $year = $showAll
            ? null
            : ($academicYears->firstWhere('id', (int) $requested) ?? $academicYears->first());

        $results = ExamResult::allYears()
            ->where('student_id', $student->id)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            // Exam carries the same active-year scope, so eager-loading it
            // plainly left an earlier session's rows with a blank exam name.
            ->with([
                'exam' => fn ($q) => $q->withoutGlobalScopes()->with('type'),
                'academicYear',
            ])
            ->latest('exam_id')
            ->paginate(20)
            ->withQueryString();

        return view('guardianportal::results', compact('student', 'results', 'academicYears', 'year', 'showAll'));
    }
}
