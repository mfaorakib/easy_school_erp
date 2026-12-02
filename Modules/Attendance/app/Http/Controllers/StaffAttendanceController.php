<?php

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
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
        $date = AttendanceDate::resolve($request);

        return view('attendance::staff.index', [
            'statuses' => AttendanceStatus::markable(),
            'date' => $date,
            'roster' => $this->service->staffRoster($date),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            // A record of something that already happened: not in the future, and not years back.
            'date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.AttendanceDate::earliest()],
            'status' => ['required', 'array', 'min:1', 'max:2000'],
            'status.*' => ['required', 'in:P,L,A,F'],
            'note' => ['array'],
            // The column is a varchar(255): a longer note died with a 500 (data too long).
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->service->saveStaffAttendance($data['date'], $data['status'], $request->input('note', []));

        // Same behaviour as the student sheet: an id that is not on the roster is skipped, never a 500 —
        // and a sheet where NOTHING matched is an error, not a cheerful "saved for 0".
        if ($count === 0) {
            throw ValidationException::withMessages(['status' => __('a2.attendance_none_valid_staff')]);
        }

        $skipped = count($data['status']) - $count;

        $redirect = redirect()
            ->route('attendance.staff.index', ['date' => $data['date']])
            ->with('status', __('a2.attendance_saved_staff', ['n' => $count]));

        return $skipped > 0 ? $redirect->with('error', __('a2.attendance_skipped', ['n' => $skipped])) : $redirect;
    }
}
