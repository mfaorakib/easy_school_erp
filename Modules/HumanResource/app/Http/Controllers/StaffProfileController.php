<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Documents\Models\CertificateTemplate;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\Profile\ProfileTabs;
use Modules\HumanResource\Services\Profile\StaffProfileService;
use Modules\HumanResource\Services\Profile\Tables;

/**
 * The tabbed staff / teacher profile (route hr.staff.show, permission hr.view).
 *
 * `?tab=` picks the tab and `?year=` the academic session (or "all"). Only the active tab's heavy
 * queries run; the header and KPI strip are cheap aggregates. A tab the viewer may not open is a 403
 * (it is not even listed); a tab whose module is not installed, or a teaching tab of a non-teaching
 * staff member, falls back to the overview.
 *
 * Reached through StaffController::show(), which owns the route's permission middleware.
 */
class StaffProfileController extends Controller
{
    public function __construct(private readonly StaffProfileService $profile) {}

    public function show(Request $request, Staff $staff)
    {
        $requested = (string) $request->query('tab', ProfileTabs::DEFAULT);
        $tab = array_key_exists($requested, ProfileTabs::TABS) ? $requested : ProfileTabs::DEFAULT;

        abort_unless(ProfileTabs::allowed($request->user(), $tab), 403);

        $staff->load(['designation', 'department', 'user.roles']);

        $ctx = $this->profile->context($request, $staff, $tab);

        if (! $ctx->can($tab)) {
            $tab = ProfileTabs::DEFAULT;
            $ctx = $this->profile->context($request, $staff, $tab);
        }

        // The "print appointment letter" button — only looked up for someone who can use it. Matching on the English
        // display name means a school that renames or translates the template loses the button, so the slug-ish
        // name works too.
        $appointmentTemplateId = $request->user()?->can('documents.generate') && Tables::has('certificate_templates')
            ? CertificateTemplate::query()->whereIn('name', ['Appointment Letter', 'appointment_letter'])->value('id')
            : null;

        return view('humanresource::staff.show', [
            'staff' => $staff,
            'ctx' => $ctx,
            'tab' => $tab,
            'kpis' => $this->profile->kpis($ctx, $request->user()),
            'd' => $this->profile->tabData($ctx, $request),
            'photoUrl' => $staff->photoUrl(),
            'appointmentTemplateId' => $appointmentTemplateId,
        ]);
    }
}
