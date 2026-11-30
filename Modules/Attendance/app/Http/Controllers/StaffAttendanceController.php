<?php

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Services\AttendanceService;

class StaffAttendanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:attendance.staff.view', only: ['index']),
            new Middleware('permission:attendance.staff.mark', only: ['store']),
        ];
    }

    public function __construct(private readonly AttendanceService $service) {}

    public function index(Request $request)
    {
        $date = $this->resolveDate($request);

        return view('attendance::staff.index', [
            'statuses' => AttendanceStatus::markable(),
            'date' => $date,
            'roster' => $this->service->staffRoster($date),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            // A record of something that already happened — a future date is a typo.
            'date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', 'array', 'min:1'],
            'status.*' => ['required', 'in:P,L,A,F'],
            'note' => ['array'],
            // The column is a varchar(255): a longer note died with a 500 (data too long).
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->service->saveStaffAttendance($data['date'], $data['status'], $request->input('note', []));

        return redirect()
            ->route('attendance.staff.index', ['date' => $data['date']])
            ->with('status', "Attendance saved for {$count} staff.");
    }

    /** A malformed ?date= (e.g. hand-edited in the URL) must fall back to today, not throw. */
    private function resolveDate(Request $request): string
    {
        $raw = $request->query('date');

        if (! $raw || ! \DateTime::createFromFormat('Y-m-d', $raw)) {
            return now()->toDateString();
        }

        return $raw;
    }
}
