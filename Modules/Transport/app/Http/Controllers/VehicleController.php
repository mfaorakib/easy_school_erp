<?php

namespace Modules\Transport\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\Vehicle;

class VehicleController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:transport.view', only: ['index', 'show']),
            new Middleware('permission:transport.create', only: ['create', 'store']),
            new Middleware('permission:transport.edit', only: ['edit', 'update']),
            new Middleware('permission:transport.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Vehicle::class;
    }

    public function index(Request $request)
    {
        $vehicles = $this->scopeTrash(Vehicle::query()->withCount('studentTransports'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['vehicle_no', 'model', 'driver_name', 'driver_phone']))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true),
                fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderBy('vehicle_no')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('transport::vehicles.index', compact('vehicles'));
    }

    public function show(Vehicle $vehicle)
    {
        $vehicle->loadCount('studentTransports');

        $routes = $vehicle->routes()->orderBy('name')->paginate(10, ['*'], 'routes_page')->withQueryString();
        $students = $vehicle->studentTransports()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'route'])
            ->latest('id')->paginate(10, ['*'], 'students_page')->withQueryString();

        return view('transport::vehicles.show', compact('vehicle', 'routes', 'students'));
    }

    public function create()
    {
        return view('transport::vehicles.form', ['vehicle' => new Vehicle(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        Vehicle::create($this->validated($request));

        return redirect()->route('transport.vehicles.index')->with('status', __('a8.vehicle_added'));
    }

    public function edit(Vehicle $vehicle)
    {
        return view('transport::vehicles.form', ['vehicle' => $vehicle]);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($this->validated($request, $vehicle));

        return redirect()->route('transport.vehicles.index')->with('status', __('a8.vehicle_updated'));
    }

    public function destroy(Vehicle $vehicle)
    {
        $vehicle->delete();

        return redirect()->route('transport.vehicles.index')->with('status', __('kit.trashed', ['name' => $vehicle->vehicle_no]));
    }

    /** "Delete forever" would strip the vehicle from every student seated on it. */
    protected function beforeForceDelete(Model $model): void
    {
        if (StudentTransport::allYears()->withTrashed()->where('vehicle_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'vehicle in use', [], new \RuntimeException('vehicle in use'));
        }
    }

    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $data = $request->validate([
            'vehicle_no' => ['required', 'string', 'max:50',
                Rule::unique('vehicles', 'vehicle_no')->ignore($vehicle?->id)],
            'model' => ['nullable', 'string', 'max:150'],
            'driver_name' => ['nullable', 'string', 'max:150'],
            'driver_phone' => ['nullable', 'string', 'max:50', new PhoneNumber],
            'driver_license' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
        ], [
            'vehicle_no.unique' => __('a8.vehicle_no_taken'),
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($vehicle?->is_active ?? true);

        return $data;
    }
}
