<?php

namespace Modules\Biometric\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        // A hand-edited ?q[]=x would otherwise be an "Array to string" 500.
        $deviceUserId = Str::limit($this->text($request->input('device_user_id')), 191, '');
        $type = $request->input('type', 'student') === 'staff' ? 'staff' : 'student';
        $q = Str::limit($this->text($request->input('q')), 100, '');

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
            'devices' => BiometricDevice::orderBy('name')->get(),
            'deviceId' => $deviceId,
            'deviceUserId' => $deviceUserId,
            'type' => $type,
            'q' => $q,
            'results' => $results,
        ]);
    }

    public function store(Request $request, BiometricSyncService $service)
    {
        $data = $request->validate([
            'biometric_device_id' => ['required', 'integer', 'min:1', 'exists:biometric_devices,id'],
            'device_user_id' => ['required', 'string', 'max:191'],
            'enrollable_type' => ['required', 'in:student,staff'],
            // Not just "an integer": an absurdly large id used to sail through to a 404.
            'enrollable_id' => ['required', 'integer', 'min:1'],
        ], [
            'biometric_device_id.exists' => 'That device does not exist.',
        ]);

        $modelClass = $data['enrollable_type'] === 'staff' ? Staff::class : Student::class;
        $label = $data['enrollable_type'] === 'staff' ? 'staff member' : 'student';
        $person = $modelClass::find($data['enrollable_id']);

        if (! $person) {
            throw ValidationException::withMessages(['enrollable_id' => "That {$label} does not exist."]);
        }

        // The table has TWO unique keys - (device, device user id) and
        // (device, person) - so both ways of double-mapping are caught here as
        // a message on the form, not left to the database as a 500.
        $errors = [];

        $takenId = BiometricEnrollment::with('enrollable')
            ->where('biometric_device_id', $data['biometric_device_id'])
            ->where('device_user_id', $data['device_user_id'])
            ->first();
        if ($takenId) {
            $errors['device_user_id'] = "Device user id \"{$data['device_user_id']}\" is already mapped on this device (to ".$this->personName($takenId).'). Remove that mapping first if it is wrong.';
        }

        $takenPerson = BiometricEnrollment::where('biometric_device_id', $data['biometric_device_id'])
            ->where('enrollable_type', $modelClass)
            ->where('enrollable_id', $person->getKey())
            ->first();
        if ($takenPerson) {
            $errors['enrollable_id'] = ucfirst($label).' '.($person->full_name ?? '#'.$person->getKey())." is already mapped on this device as device user id \"{$takenPerson->device_user_id}\" - one person can only have one id per device.";
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $enrollment = BiometricEnrollment::create([
                'biometric_device_id' => $data['biometric_device_id'],
                'device_user_id' => $data['device_user_id'],
                'enrollable_type' => $modelClass,
                'enrollable_id' => $person->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone else saved the same mapping between the check and the insert.
            throw ValidationException::withMessages(['device_user_id' => 'This mapping was just created by someone else - reload the page.']);
        }

        $service->reprocessForEnrollment($enrollment);

        return redirect()->route('biometric.enrollments.index')->with('status', 'Mapped — past punches for this device user id have been applied.');
    }

    public function destroy(BiometricEnrollment $enrollment)
    {
        $enrollment->delete();

        return redirect()->route('biometric.enrollments.index')->with('status', 'Mapping removed.');
    }

    private function personName(BiometricEnrollment $enrollment): string
    {
        return $enrollment->enrollable?->full_name ?? '#'.$enrollment->enrollable_id;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
