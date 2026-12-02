<?php

namespace Modules\Asset\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Models\AssetLocation;

class AssetLocationController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.masters.view', only: ['index', 'show']),
            new Middleware('permission:assets.masters.create', only: ['create', 'store']),
            new Middleware('permission:assets.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:assets.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return AssetLocation::class;
    }

    public function index(Request $request)
    {
        $locations = $this->scopeTrash(AssetLocation::query()->withCount('assets'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('asset::locations.index', compact('locations'));
    }

    public function show(AssetLocation $location)
    {
        $location->loadCount('assets');

        return view('asset::locations.show', compact('location'));
    }

    public function create()
    {
        return view('asset::locations.form', ['location' => new AssetLocation(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $location = AssetLocation::create($this->validated($request));

        return redirect()->route('assets.locations.index')->with('status', __('a7.created', ['name' => $location->name]));
    }

    public function edit(AssetLocation $location)
    {
        return view('asset::locations.form', compact('location'));
    }

    public function update(Request $request, AssetLocation $location)
    {
        $location->update($this->validated($request));

        return redirect()->route('assets.locations.index')->with('status', __('a7.updated', ['name' => $location->name]));
    }

    public function destroy(AssetLocation $location)
    {
        if ($location->assets()->exists()) {
            return back()->with('error', __('a7.location_has_assets', ['name' => $location->name]));
        }

        $location->delete();

        return redirect()->route('assets.locations.index')->with('status', __('kit.trashed', ['name' => $location->name]));
    }

    /** Same rule as destroy(): a location that still holds assets stays. */
    protected function bulkDelete(Model $model): void
    {
        if ($model->assets()->exists()) {
            throw ValidationException::withMessages(['ids' => __('a7.location_has_assets', ['name' => $model->name])]);
        }

        $model->delete();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
