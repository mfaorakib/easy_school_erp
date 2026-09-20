<?php

namespace Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Asset\Models\Asset;
use Modules\Asset\Models\AssetCategory;
use Modules\Asset\Models\AssetLocation;
use Modules\HumanResource\Models\Staff;

class AssetController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.view', only: ['index', 'show']),
            new Middleware('permission:assets.create', only: ['create', 'store']),
            new Middleware('permission:assets.edit', only: ['edit', 'update', 'dispose']),
            new Middleware('permission:assets.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $categoryId = $request->input('category_id');
        $status = $request->input('status');

        $assets = Asset::with(['category', 'location'])
            ->when($categoryId, fn ($q) => $q->where('asset_category_id', $categoryId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('asset::assets.index', [
            'assets'     => $assets,
            'categories' => AssetCategory::active()->orderBy('name')->get(),
            'categoryId' => $categoryId,
            'status'     => $status,
        ]);
    }

    public function create()
    {
        return view('asset::assets.form', ['asset' => new Asset] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();

        // `asset_code` is UNIQUE, so the old literal 'PENDING' placeholder made
        // two simultaneous registrations collide on it (duplicate-key 500).
        // A per-row temporary value keeps the insert collision-free, then the
        // final AST-nnnnn code is derived from the id inside the same
        // transaction so no asset is ever left holding the placeholder.
        $asset = DB::transaction(function () use ($data) {
            $asset = Asset::create($data + ['asset_code' => 'TMP-'.Str::random(20)]);
            $asset->update(['asset_code' => 'AST-'.str_pad((string) $asset->id, 5, '0', STR_PAD_LEFT)]);

            return $asset;
        });

        return redirect()->route('assets.index')->with('status', 'Asset registered.');
    }

    public function show(Asset $asset)
    {
        $asset->load(['category', 'location', 'assignee', 'creator']);

        return view('asset::assets.show', compact('asset'));
    }

    public function edit(Asset $asset)
    {
        return view('asset::assets.form', ['asset' => $asset] + $this->formData());
    }

    public function update(Request $request, Asset $asset)
    {
        $asset->update($this->validated($request));

        return redirect()->route('assets.index')->with('status', 'Asset updated.');
    }

    public function dispose(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'disposed_at'      => ['required', 'date'],
            'disposal_reason'  => ['required', 'string', 'max:255'],
        ]);

        $asset->update($data + ['status' => Asset::STATUS_DISPOSED]);

        return redirect()->route('assets.show', $asset)->with('status', 'Asset marked as disposed.');
    }

    public function destroy(Asset $asset)
    {
        $asset->delete();

        return redirect()->route('assets.index')->with('status', 'Asset deleted.');
    }

    private function formData(): array
    {
        return [
            'categories' => AssetCategory::active()->orderBy('name')->get(),
            'locations'  => AssetLocation::active()->orderBy('name')->get(),
            'staff'      => Staff::where('is_active', true)->orderBy('full_name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'               => ['required', 'string', 'max:200'],
            'asset_category_id'  => ['required', 'exists:asset_categories,id'],
            'asset_location_id'  => ['nullable', 'exists:asset_locations,id'],
            'assigned_to'        => ['nullable', 'exists:staff,id'],
            'purchase_date'      => ['required', 'date', 'before_or_equal:today'],
            'purchase_cost'      => ['required', 'numeric', 'min:0'],
            // lte:purchase_cost — a salvage value above the purchase cost makes
            // (cost − salvage) / life negative, so depreciation ran backwards
            // and inflated the asset's book value above what was paid for it.
            'salvage_value'      => ['nullable', 'numeric', 'min:0', 'lte:purchase_cost'],
            'useful_life_years'  => ['required', 'integer', 'min:1', 'max:100'],
            'supplier'           => ['nullable', 'string', 'max:200'],
            'status'             => ['required', 'in:in_use,under_repair,disposed'],
            'notes'              => ['nullable', 'string'],
        ]);
    }
}
