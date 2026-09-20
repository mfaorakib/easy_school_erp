<?php

namespace Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Asset\Models\AssetLocation;

class AssetLocationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.masters.view', only: ['index']),
            new Middleware('permission:assets.masters.create', only: ['create', 'store']),
            new Middleware('permission:assets.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:assets.masters.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('asset::locations.index', ['locations' => AssetLocation::withCount('assets')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('asset::locations.form', ['location' => new AssetLocation]);
    }

    public function store(Request $request)
    {
        AssetLocation::create($this->validated($request));

        return redirect()->route('assets.locations.index')->with('status', 'Location created.');
    }

    public function edit(AssetLocation $location)
    {
        return view('asset::locations.form', compact('location'));
    }

    public function update(Request $request, AssetLocation $location)
    {
        $location->update($this->validated($request));

        return redirect()->route('assets.locations.index')->with('status', 'Location updated.');
    }

    public function destroy(AssetLocation $location)
    {
        abort_if($location->assets()->exists(), 422, 'Cannot delete a location that has assets assigned to it.');

        $location->delete();

        return redirect()->route('assets.locations.index')->with('status', 'Location deleted.');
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
