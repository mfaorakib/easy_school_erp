<?php

namespace Modules\Transport\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;

/**
 * Which vehicles serve which route. The rows of the list are the routes; the
 * assignment itself is the route_vehicle pivot, so it has no trash of its own:
 * "delete" here clears the route's vehicles, while routes and vehicles keep
 * their own Active | Trash tabs.
 */
class RouteVehicleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:transport.view', only: ['index']),
            new Middleware('permission:transport.edit', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(Request $request)
    {
        $routes = TransportRoute::query()->with(['vehicles' => fn ($q) => $q->orderBy('vehicle_no')])->withCount('vehicles')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'vehicles.vehicle_no', 'vehicles.driver_name']))
            ->when($request->query('assigned') === 'yes', fn ($q) => $q->has('vehicles'))
            ->when($request->query('assigned') === 'no', fn ($q) => $q->doesntHave('vehicles'))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('transport::assign_vehicles.index', compact('routes'));
    }

    public function create(Request $request)
    {
        $route = $request->integer('route') ? TransportRoute::find($request->integer('route')) : null;

        return view('transport::assign_vehicles.form', $this->formData($route));
    }

    public function store(Request $request)
    {
        $routeId = $request->validate([
            'transport_route_id' => ['required', Rule::exists('transport_routes', 'id')->whereNull('deleted_at')],
        ])['transport_route_id'];

        return $this->save($request, TransportRoute::findOrFail($routeId));
    }

    public function edit(TransportRoute $transportRoute)
    {
        return view('transport::assign_vehicles.form', $this->formData($transportRoute));
    }

    public function update(Request $request, TransportRoute $transportRoute)
    {
        return $this->save($request, $transportRoute);
    }

    public function destroy(TransportRoute $transportRoute)
    {
        $transportRoute->vehicles()->sync([]);

        return redirect()->route('transport.assign-vehicles.index')->with('status', __('a8.vehicles_cleared', ['name' => $transportRoute->name]));
    }

    private function save(Request $request, TransportRoute $route)
    {
        $data = $request->validate([
            'vehicles' => ['nullable', 'array', 'max:200'],
            'vehicles.*' => ['integer', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
        ]);

        $route->vehicles()->sync($data['vehicles'] ?? []);

        return redirect()->route('transport.assign-vehicles.index')->with('status', __('a8.vehicles_assigned'));
    }

    private function formData(?TransportRoute $route): array
    {
        return [
            'route' => $route,
            'routes' => TransportRoute::orderBy('name')->pluck('name', 'id'),
            'vehicles' => Vehicle::where('is_active', true)->orderBy('vehicle_no')->get()
                ->mapWithKeys(fn (Vehicle $v) => [$v->id => $v->vehicle_no.($v->driver_name ? ' — '.$v->driver_name : '')]),
            'selected' => $route ? $route->vehicles()->pluck('vehicles.id')->all() : [],
        ];
    }
}
