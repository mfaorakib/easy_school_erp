<?php

namespace Modules\Transport\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\Student;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Modules\Transport\Services\TransportService;
use RuntimeException;

/**
 * A student's route + vehicle for the active year. "Delete" takes the student off
 * transport (soft delete); the Trash tab lists the unassigned ones and Restore puts
 * them back on, as long as their vehicle still has a seat.
 */
class StudentTransportController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as private baseRestore;
        bulk as private baseBulk;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:transport.view', only: ['index', 'show']),
            new Middleware('permission:transport.edit', only: ['create', 'store', 'edit', 'update', 'unassign']),
            new Middleware('permission:transport.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly TransportService $service) {}

    protected function trashModel(): string
    {
        return StudentTransport::class;
    }

    protected function trashName(\Illuminate\Database\Eloquent\Model $model): string
    {
        return $model->student?->full_name ?? '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $assignments = $this->scopeTrash(
            StudentTransport::query()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'route', 'vehicle']),
            $request
        )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'route.name', 'vehicle.vehicle_no']))
            ->when($request->integer('route_id'), fn ($q, $id) => $q->where('transport_route_id', $id))
            ->when($request->integer('vehicle_id'), fn ($q, $id) => $q->where('vehicle_id', $id))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('transport::students.index', [
            'assignments' => $assignments,
            'routes' => TransportRoute::orderBy('name')->pluck('name', 'id'),
            'vehicles' => Vehicle::orderBy('vehicle_no')->pluck('vehicle_no', 'id'),
        ]);
    }

    public function show(StudentTransport $assignment)
    {
        $assignment->load(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'route', 'vehicle']);

        return view('transport::students.show', compact('assignment'));
    }

    public function create()
    {
        return view('transport::students.form', ['assignment' => new StudentTransport] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
        ] + $this->placementRules());

        return $this->place($data);
    }

    public function edit(StudentTransport $assignment)
    {
        $assignment->load('student');

        return view('transport::students.form', compact('assignment') + $this->formData());
    }

    public function update(Request $request, StudentTransport $assignment)
    {
        $data = $request->validate($this->placementRules());

        return $this->place($data + ['student_id' => $assignment->student_id]);
    }

    public function destroy(StudentTransport $assignment)
    {
        $assignment->delete();

        return redirect()->route('transport.students.index')->with('status', __('kit.trashed', ['name' => $this->trashName($assignment)]));
    }

    /** The older "Unassign" button posts the student's id. */
    public function unassign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required'],
        ]);

        $this->service->unassignStudent((int) $data['student_id']);

        return redirect()->back()->with('status', __('a8.removed'));
    }

    /** Restore puts the student back on the vehicle, so the seat count must still allow it. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $row = $this->trashQuery()->findOrFail($id);

        if ($row->trashed() && ($why = $this->cannotRestore($row))) {
            return back()->with('error', $why);
        }

        return $this->baseRestore($request, $id);
    }

    public function bulk(Request $request): RedirectResponse
    {
        if ($request->input('action') !== 'restore') {
            return $this->baseBulk($request);
        }

        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required'],
        ], ['ids.required' => __('kit.bulk_none')]);

        $done = $skipped = 0;
        foreach ($this->trashQuery()->whereKey($request->input('ids'))->get() as $row) {
            if (! $row->trashed() || $this->cannotRestore($row)) {
                $skipped++;

                continue;
            }
            $row->restore();
            $done++;
        }

        $back = back()->with('status', __('kit.bulk_restored', ['n' => $done]));

        return $skipped > 0 ? $back->with('error', __('kit.bulk_skipped', ['n' => $skipped])) : $back;
    }

    private function cannotRestore(StudentTransport $row): ?string
    {
        if ($row->route?->trashed()) {
            return __('a8.restore_route_first', ['name' => $row->route->name]);
        }

        $vehicle = $row->vehicle;
        if ($vehicle) {
            if ($vehicle->trashed()) {
                return __('a8.restore_vehicle_first', ['name' => $vehicle->vehicle_no]);
            }
            if ($vehicle->capacity > 0 && StudentTransport::where('vehicle_id', $vehicle->id)->count() >= $vehicle->capacity) {
                return __('a8.vehicle_full', ['vehicle' => $vehicle->vehicle_no, 'capacity' => $vehicle->capacity]);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function placementRules(): array
    {
        return [
            'transport_route_id' => ['required', Rule::exists('transport_routes', 'id')->whereNull('deleted_at')],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function place(array $data): RedirectResponse
    {
        $routeId = (int) $data['transport_route_id'];
        $vehicleId = ! empty($data['vehicle_id']) ? (int) $data['vehicle_id'] : null;

        // The seat must be on a vehicle that actually serves the chosen route (QA M-10).
        if ($vehicleId !== null && ! TransportRoute::findOrFail($routeId)->vehicles()->whereKey($vehicleId)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => __('a8.vehicle_not_on_route')]);
        }

        try {
            $this->service->assignStudent((int) $data['student_id'], $routeId, $vehicleId);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['vehicle_id' => $e->getMessage()]);
        }

        return redirect()->route('transport.students.index')->with('status', __('a8.student_assigned'));
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'hasStudents' => Student::where('is_active', true)->exists(),
            'routes' => TransportRoute::where('is_active', true)->orderBy('name')->get(),
            'vehicles' => Vehicle::where('is_active', true)->with('routes:id')->orderBy('vehicle_no')->get(),
        ];
    }
}
