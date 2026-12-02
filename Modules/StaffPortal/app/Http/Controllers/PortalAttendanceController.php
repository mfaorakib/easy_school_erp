<?php

namespace Modules\StaffPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\StaffPortal\Services\StaffPortalService;

/**
 * A staff member's own attendance history, scoped to the logged-in user's
 * own Staff record via StaffPortalService::assertStaff() first — a staff
 * member never sees anyone else's attendance rows through this controller.
 */
class PortalAttendanceController extends Controller
{
    public function __construct(
        private readonly StaffPortalService $portal,
    ) {}

    public function index(Request $request)
    {
        $staff = $this->portal->assertStaff($request->user());

        // A hand-edited ?from=garbage used to throw inside Carbon::parse (a 500).
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $request->filled('from')
            ? Carbon::parse($request->query('from'))->startOfDay()
            : Carbon::now()->startOfMonth();

        $to = $request->filled('to')
            ? Carbon::parse($request->query('to'))->startOfDay()
            : Carbon::now()->startOfDay();

        $base = StaffAttendance::where('staff_id', $staff->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);

        $records = (clone $base)->orderBy('date')->paginate(20)->withQueryString();

        // Counted over the whole range, not just the page being shown.
        $counts = (clone $base)->toBase()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $summary = collect(AttendanceStatus::cases())
            ->map(fn (AttendanceStatus $status) => [
                'status' => $status,
                'label' => $status->label(),
                'count' => (int) ($counts[$status->value] ?? 0),
            ])
            ->filter(fn (array $row) => $row['count'] > 0)
            ->values();

        return view('staffportal::attendance', compact('staff', 'records', 'summary', 'from', 'to'));
    }
}
