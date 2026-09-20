<?php

namespace Modules\Biometric\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Models\BiometricLog;
use Modules\Biometric\Services\BiometricSyncService;
use Modules\HumanResource\Models\Staff;

class BiometricEnrollmentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:biometric.view', only: ['index']),
            new Middleware('permission:biometric.create', only: ['create', 'store']),
            new Middleware('permission:biometric.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $enrollments = BiometricEnrollment::with(['device', 'enrollable'])->orderByDesc('id')->paginate(25);

        $unmapped = BiometricLog::whereNull('enrollable_type')
            ->selectRaw('biometric_device_id, device_user_id, MIN(punch_time) as first_seen, MAX(punch_time) as last_seen, COUNT(*) as punches')
            ->groupBy('biometric_device_id', 'device_user_id')
            ->with('device')
            ->orderByDesc('last_seen')
            ->get();

        return view('biometric::enrollments.index', compact('enrollments', 'unmapped'));
    }

    public function create(Request $request)
    {
        $deviceId = $request->integer('device_id') ?: null;
        $deviceUserId = $request->string('device_user_id')->toString();
        $type = $request->input('type', 'student') === 'staff' ? 'staff' : 'student';
        $q = $request->string('q')->toString();

        $results = collect();
        if ($q !== '') {
            $results = $type === 'staff'
                ? Staff::where('is_active', true)
                    ->where(fn ($query) => $query->where('full_name', 'like', "%{$q}%")->orWhere('staff_no', 'like', "%{$q}%"))
                    ->orderBy('full_name')->limit(25)->get()
                : Student::where(fn ($query) => $query->where('full_name', 'like', "%{$q}%")->orWhere('admission_no', 'like', "%{$q}%"))
                    ->orderBy('full_name')->limit(25)->get();
        }

        return view('biometric::enrollments.form', [
            'devices'      => BiometricDevice::orderBy('name')->get(),
            'deviceId'     => $deviceId,
            'deviceUserId' => $deviceUserId,
            'type'         => $type,
            'q'            => $q,
            'results'      => $results,
        ]);
    }

    public function store(Request $request, BiometricSyncService $service)
    {
        $data = $request->validate([
            'biometric_device_id' => ['required', 'exists:biometric_devices,id'],
            'device_user_id'      => ['required', 'string', 'max:191'],
            'enrollable_type'     => ['required', 'in:student,staff'],
            'enrollable_id'       => ['required', 'integer'],
        ]);

        $modelClass = $data['enrollable_type'] === 'staff' ? Staff::class : Student::class;
        abort_unless($modelClass::whereKey($data['enrollable_id'])->exists(), 404);

        $enrollment = BiometricEnrollment::create([
            'biometric_device_id' => $data['biometric_device_id'],
            'device_user_id'      => $data['device_user_id'],
            'enrollable_type'     => $modelClass,
            'enrollable_id'       => $data['enrollable_id'],
        ]);

        $service->reprocessForEnrollment($enrollment);

        return redirect()->route('biometric.enrollments.index')->with('status', 'Mapped — past punches for this device user id have been applied.');
    }

    public function destroy(BiometricEnrollment $enrollment)
    {
        $enrollment->delete();

        return redirect()->route('biometric.enrollments.index')->with('status', 'Mapping removed.');
    }
}
