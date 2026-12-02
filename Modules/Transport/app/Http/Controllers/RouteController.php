<?php

namespace Modules\Transport\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;

class RouteController extends Controller implements HasMiddleware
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
        return TransportRoute::class;
    }

    public function index(Request $request)
    {
        $routes = $this->scopeTrash(TransportRoute::query()->withCount(['vehicles', 'studentTransports']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'start_point', 'end_point']))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true),
                fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('transport::routes.index', compact('routes'));
    }

    public function show(Request $request, TransportRoute $route)
    {
        $route->loadCount(['vehicles', 'studentTransports']);

        $vehicles = $route->vehicles()->orderBy('vehicle_no')->paginate(10, ['*'], 'vehicles_page')->withQueryString();
        $students = $route->studentTransports()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'vehicle'])
            ->latest('id')->paginate(10, ['*'], 'students_page')->withQueryString();

        return view('transport::routes.show', compact('route', 'vehicles', 'students'));
    }

    public function create()
    {
        return view('transport::routes.form', ['route' => new TransportRoute(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        TransportRoute::create($this->validated($request));

        return redirect()->route('transport.routes.index')->with('status', __('a8.route_added'));
    }

    public function edit(TransportRoute $route)
    {
        return view('transport::routes.form', ['route' => $route]);
    }

    public function update(Request $request, TransportRoute $route)
    {
        $route->update($this->validated($request, $route));

        return redirect()->route('transport.routes.index')->with('status', __('a8.route_updated'));
    }

    public function destroy(TransportRoute $route)
    {
        $route->delete();

        return redirect()->route('transport.routes.index')->with('status', __('kit.trashed', ['name' => $route->name]));
    }

    /** "Delete forever" would cascade away every student's transport row on this route. */
    protected function beforeForceDelete(Model $model): void
    {
        if (StudentTransport::allYears()->withTrashed()->where('transport_route_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'route in use', [], new \RuntimeException('route in use'));
        }
    }

    private function validated(Request $request, ?TransportRoute $route = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150',
                Rule::unique('transport_routes', 'name')->ignore($route?->id)],
            'fare' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'start_point' => ['nullable', 'string', 'max:150'],
            'end_point' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => __('a8.route_name_taken'),
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($route?->is_active ?? true);

        return $data;
    }
}
