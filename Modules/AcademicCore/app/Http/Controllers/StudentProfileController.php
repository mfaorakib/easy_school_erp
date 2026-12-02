<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentProfile\ProfileTabs;
use Modules\AcademicCore\Services\StudentProfile\StudentProfileService;
use Modules\Documents\Services\DocumentService;

/**
 * The 360-degree student profile (route academic.students.show, permission students.view).
 *
 * A tabbed page: ?tab= picks the tab and ?year= the academic session (or "all"). Only the
 * active tab's heavy queries run; the header and KPI strip are cheap aggregates. A tab the
 * viewer may not open is a 403 (it is not even listed); a tab whose module is not installed,
 * or an unknown one, falls back to the overview.
 *
 * Reached through StudentController::show(), which owns the route's permission middleware and
 * the "has history" check this page reports.
 */
class StudentProfileController extends Controller
{
    public function __construct(private readonly StudentProfileService $profile) {}

    /** @param  list<string>  $history  translated reasons why the student can only be deactivated, never deleted */
    public function show(Request $request, Student $student, array $history = [])
    {
        $requested = (string) $request->query('tab', ProfileTabs::DEFAULT);
        $tab = ProfileTabs::known($requested) ? $requested : ProfileTabs::DEFAULT;

        abort_unless(ProfileTabs::allowed($request->user(), $tab), 403);

        if (! in_array($tab, ProfileTabs::installed(), true)) {
            $tab = ProfileTabs::DEFAULT;
        }

        $student->load(['guardian', 'gender']);

        $ctx = $this->profile->context($request, $student, $tab);

        return view('academiccore::students.show', [
            'student' => $student,
            'ctx' => $ctx,
            'tab' => $tab,
            'kpis' => $this->profile->kpis($ctx, $request->user()),
            'history' => $history,
            'photoUrl' => DocumentService::media($student->photo),
            'd' => $this->profile->tabData($ctx, $request),
        ]);
    }
}
