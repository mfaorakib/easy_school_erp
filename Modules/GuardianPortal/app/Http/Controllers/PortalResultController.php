<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Examination\Models\ExamResult;
use Modules\GuardianPortal\Services\GuardianPortalService;

/**
 * Published exam results for one child — GPA, grade, pass/fail per exam.
 * Gated the same way as every other specific-student screen in this portal:
 * assertOwnsChild() first, so one family can't see another's results by
 * editing the URL.
 */
class PortalResultController extends Controller
{
    public function __construct(private readonly GuardianPortalService $portal) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));

        $results = ExamResult::where('student_id', $student->id)
            ->with('exam.type')
            ->latest('exam_id')
            ->paginate(20);

        return view('guardianportal::results', compact('student', 'results'));
    }
}
