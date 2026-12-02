<?php

namespace Modules\Biometric\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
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
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:biometric.view', only: ['index', 'show']),
            new Middleware('permission:biometric.create', only: ['create', 'store']),
            new Middleware('permission:biometric.edit', only: ['edit', 'update']),
            new Middleware('permission:biometric.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return BiometricEnrollment::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->enrollable?->full_name ?? '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $term = Str::limit($this->text($request->query('q')), 100, '');

        $enrollments = $this->scopeTrash(BiometricEnrollment::query()->with(['device', 'enrollable']), $request)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $q->where(function ($w) use ($like) {
                    $w->where('device_user_id', 'like', $like)
                        ->orWhereHas('device', fn ($d) => $d->where('name', 'like', $like))
                        ->orWhereHasMorph('enrollable', [Student::class, Staff::class], fn ($p) => $p->where('full_name', 'like', $like));
                });
            })
            ->when($this->id($request->query('device_id')), fn ($q, $id) => $q->where('biometric_device_id', $id))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // Punches whose device user id nobody has been mapped to yet.
        $unmapped = BiometricLog::whereNull('enrollable_type')
            ->selectRaw('biometric_device_id, device_user_id, MIN(punch_time) as first_seen, MAX(punch_time) as last_seen, COUNT(*) as punches')
            ->groupBy('biometric_device_id', 'device_user_id')
            ->with('device')
            ->orderByDesc('last_seen')
            ->paginate(10, ['*'], 'unmapped_page')
            ->withQueryString();

        return view('biometric::enrollments.index', [
            'enrollments' => $enrollments,
            'unmapped' => $unmapped,
            'devices' => BiometricDevice::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(BiometricEnrollment $enrollment)
    {
        $enrollment->load(['device', 'enrollable']);

        $logs = BiometricLog::where('biometric_device_id', $enrollment->biometric_device_id)
            ->where('device_user_id', $enrollment->device_user_id)
            ->orderByDesc('punch_time')->paginate(10, ['*'], 'logs_page')->withQueryString();

        return view('biometric::enrollments.show', compact('enrollment', 'logs'));
    }

    public function create(Request $request)
    {
        // A hand-edited ?device_user_id[]=x would otherwise be an "Array to string" 500.
        $enrollment = new BiometricEnrollment([
            'biometric_device_id' => $this->id($request->query('device_id')),
            'device_user_id' => Str::limit($this->text($request->query('device_user_id')), 191, ''),
            'enrollable_type' => $request->query('type') === 'staff' ? Staff::class : Student::class,
        ]);

        return view('biometric::enrollments.form', ['enrollment' => $enrollment] + $this->formData());
    }

    public function store(Request $request, BiometricSyncService $service)
    {
        $data = $this->validated($request);
        $this->assertNotMappedYet($data);

        try {
            $enrollment = BiometricEnrollment::create($data);
        } catch (UniqueConstraintViolationException) {
            // Someone else saved the same mapping between the check and the insert.
            throw ValidationException::withMessages(['device_user_id' => __('a8.mapping_just_created')]);
        }

        $service->reprocessForEnrollment($enrollment);

        return redirect()->route('biometric.enrollments.index')->with('status', 'Mapped — past punches for this device user id have been applied.');
    }

    public function edit(BiometricEnrollment $enrollment)
    {
        $enrollment->load('enrollable');

        return view('biometric::enrollments.form', compact('enrollment') + $this->formData());
    }

    public function update(Request $request, BiometricEnrollment $enrollment, BiometricSyncService $service)
    {
        $data = $this->validated($request);
        $this->assertNotMappedYet($data, $enrollment);

        try {
            $enrollment->update($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['device_user_id' => __('a8.mapping_just_created')]);
        }

        $service->reprocessForEnrollment($enrollment);

        return redirect()->route('biometric.enrollments.index')->with('status', __('a8.mapping_updated'));
    }

    public function destroy(BiometricEnrollment $enrollment)
    {
        $enrollment->delete();

        return redirect()->route('biometric.enrollments.index')->with('status', __('kit.trashed', ['name' => $this->trashName($enrollment)]));
    }

    /**
     * @return array{biometric_device_id:int, device_user_id:string, enrollable_type:class-string, enrollable_id:int}
     */
    private function validated(Request $request): array
    {
        // The form has one picker per kind of person; the API-style fields stay valid too.
        if (! $request->filled('enrollable_id') && is_string($request->input('enrollable_type'))) {
            $request->merge(['enrollable_id' => $request->input($request->input('enrollable_type') === 'staff' ? 'staff_id' : 'student_id')]);
        }

        $data = $request->validate([
            'biometric_device_id' => ['required', 'integer', 'min:1', 'exists:biometric_devices,id,deleted_at,NULL'],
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

        return [
            'biometric_device_id' => (int) $data['biometric_device_id'],
            'device_user_id' => $data['device_user_id'],
            'enrollable_type' => $modelClass,
            'enrollable_id' => (int) $person->getKey(),
        ];
    }

    /**
     * The table has TWO unique keys - (device, device user id) and (device, person) -
     * so both ways of double-mapping are caught here as a message on the form, not left
     * to the database as a 500. A mapping in the Trash still holds its keys, so those
     * count too (and the message says where to look).
     */
    private function assertNotMappedYet(array $data, ?BiometricEnrollment $ignore = null): void
    {
        $errors = [];

        $takenId = BiometricEnrollment::withTrashed()->with('enrollable')
            ->where('biometric_device_id', $data['biometric_device_id'])
            ->where('device_user_id', $data['device_user_id'])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))
            ->first();
        if ($takenId) {
            $errors['device_user_id'] = "Device user id \"{$data['device_user_id']}\" is already mapped on this device (to ".$this->personName($takenId).')'
                .($takenId->trashed() ? ' '.__('a8.mapping_in_trash') : '. Remove that mapping first if it is wrong.');
        }

        $takenPerson = BiometricEnrollment::withTrashed()
            ->where('biometric_device_id', $data['biometric_device_id'])
            ->where('enrollable_type', $data['enrollable_type'])
            ->where('enrollable_id', $data['enrollable_id'])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))
            ->first();
        if ($takenPerson) {
            $person = $data['enrollable_type']::find($data['enrollable_id']);
            $label = $data['enrollable_type'] === Staff::class ? 'Staff member' : 'Student';
            $errors['enrollable_id'] = $label.' '.($person->full_name ?? '#'.$person->getKey())." is already mapped on this device as device user id \"{$takenPerson->device_user_id}\" - one person can only have one id per device."
                .($takenPerson->trashed() ? ' '.__('a8.mapping_in_trash') : '');
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'devices' => BiometricDevice::orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function personName(BiometricEnrollment $enrollment): string
    {
        return $enrollment->enrollable?->full_name ?? '#'.$enrollment->enrollable_id;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function id(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) && strlen($value) <= 18 && (int) $value > 0 ? (int) $value : null;
    }
}
