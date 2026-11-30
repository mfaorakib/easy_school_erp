<?php

namespace Modules\Transport\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Transport\Models\Vehicle;

class VehicleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:transport.view', only: ['index', 'show']),
            new Middleware('permission:transport.create', only: ['create', 'store']),
            new Middleware('permission:transport.edit', only: ['edit', 'update']),
            new Middleware('permission:transport.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('transport::vehicles.index', ['vehicles' => Vehicle::orderBy('vehicle_no')->get()]);
    }

    public function create()
    {
        return view('transport::vehicles.form', ['vehicle' => new Vehicle]);
    }

    public function store(Request $request)
    {
        Vehicle::create($this->validated($request));

        return redirect()->route('transport.vehicles.index')->with('status', 'Vehicle added.');
    }

    public function edit(Vehicle $vehicle)
    {
        return view('transport::vehicles.form', ['vehicle' => $vehicle]);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($this->validated($request));

        return redirect()->route('transport.vehicles.index')->with('status', 'Vehicle updated.');
    }

    public function destroy(Vehicle $vehicle)
    {
        $vehicle->delete();

        return redirect()->route('transport.vehicles.index')->with('status', 'Vehicle deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'vehicle_no' => ['required', 'string', 'max:50',
                new UniqueScoped(Vehicle::class, 'vehicle_no', $request->route('vehicle')?->id, 'A vehicle with this number already exists.')],
            'model' => ['nullable', 'string', 'max:150'],
            'driver_name' => ['nullable', 'string', 'max:150'],
            'driver_phone' => ['nullable', 'string', 'max:50', new PhoneNumber],
            'driver_license' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
    }
}
