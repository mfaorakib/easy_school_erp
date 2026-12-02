<?php

namespace Modules\StaffPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Services\ResignationService;
use Modules\StaffPortal\Services\StaffPortalService;

/** Staff self-service — submit and track my own resignation requests. */
class PortalResignationController extends Controller
{
    public function __construct(protected StaffPortalService $portal) {}

    public function index(Request $request): View
    {
        $staff = $this->portal->assertStaff($request->user());

        $applications = ResignationApplication::where('staff_id', $staff->id)->latest('id')->paginate(10)->withQueryString();
        $canApply = ! ResignationApplication::where('staff_id', $staff->id)->whereIn('status', ['pending', 'approved'])->exists();

        return view('staffportal::resignation.index', compact('staff', 'applications', 'canApply'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $staff = $this->portal->assertStaff($request->user());

        $open = ResignationApplication::where('staff_id', $staff->id)
            ->whereIn('status', ['pending', 'approved'])
            ->value('status');

        if ($open) {
            return redirect()
                ->route('staffportal.resignation.index')
                ->with('error', $open === 'approved' ? __('a2.resignation_has_approved') : __('a2.resignation_has_pending'));
        }

        return view('staffportal::resignation.create', compact('staff'));
    }

    public function store(Request $request, ResignationService $service): RedirectResponse
    {
        $staff = $this->portal->assertStaff($request->user());

        $data = $request->validate([
            // From tomorrow, within a year (a 2090 date is a typo), and never before they joined.
            'intended_last_day' => array_merge(['required', 'date', 'after:today', 'before_or_equal:'.now()->addYear()->toDateString()],
                $staff->date_of_joining ? ['after_or_equal:'.$staff->date_of_joining->toDateString()] : []),
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $service->apply($staff->id, $data['intended_last_day'], $data['reason'] ?? null);

        return redirect()
            ->route('staffportal.resignation.index')
            ->with('status', 'Resignation request submitted.');
    }
}
