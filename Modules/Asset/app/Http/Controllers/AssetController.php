<?php

namespace Modules\Asset\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Asset\Models\Asset;
use Modules\Asset\Models\AssetCategory;
use Modules\Asset\Models\AssetLocation;
use Modules\HumanResource\Models\Staff;

class AssetController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:assets.view', only: ['index', 'show']),
            new Middleware('permission:assets.create', only: ['create', 'store']),
            new Middleware('permission:assets.edit', only: ['edit', 'update', 'dispose']),
            new Middleware('permission:assets.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Asset::class;
    }

    public function index(Request $request)
    {
        $categoryId = $request->input('category_id');
        $status = $request->input('status');

        $assets = $this->scopeTrash(Asset::with(['category', 'location']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'asset_code', 'supplier', 'category.name', 'location.name']))
            ->when($categoryId, fn ($q) => $q->where('asset_category_id', $categoryId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('asset::assets.index', [
            'assets' => $assets,
            'categories' => AssetCategory::orderBy('name')->pluck('name', 'id'),
            'statuses' => $this->statusLabels(),
        ]);
    }

    public function create()
    {
        return view('asset::assets.form', ['asset' => new Asset(['status' => Asset::STATUS_IN_USE, 'purchase_date' => now()->toDateString(), 'salvage_value' => 0, 'useful_life_years' => 5])] + $this->formData());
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

        return redirect()->route('assets.index')->with('status', __('a7.created', ['name' => $asset->name]));
    }

    public function show(Asset $asset)
    {
        $asset->load(['category', 'location', 'assignee', 'creator']);

        return view('asset::assets.show', ['asset' => $asset, 'statuses' => $this->statusLabels()]);
    }

    public function edit(Asset $asset)
    {
        return view('asset::assets.form', ['asset' => $asset] + $this->formData($asset));
    }

    public function update(Request $request, Asset $asset)
    {
        $asset->update($this->validated($request, $asset));

        return redirect()->route('assets.index')->with('status', __('a7.updated', ['name' => $asset->name]));
    }

    /**
     * Disposal is its own action (date + reason), never a status picked on the form: an asset
     * registered straight into "Disposed" had no disposal date or reason and no history.
     */
    public function dispose(Request $request, Asset $asset)
    {
        if ($asset->isDisposed()) {
            return back()->with('error', __('a7.already_disposed'));
        }

        $data = $request->validate([
            'disposed_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$asset->purchase_date->toDateString()],
            'disposal_reason' => ['required', 'string', 'max:255'],
        ], [
            'disposed_at.before_or_equal' => __('a7.date_not_future'),
            'disposed_at.after_or_equal' => __('a7.disposal_before_purchase'),
        ]);

        $asset->update($data + ['status' => Asset::STATUS_DISPOSED]);

        return redirect()->route('assets.show', $asset)->with('status', __('a7.disposed_ok'));
    }

    public function destroy(Asset $asset)
    {
        $asset->delete();

        return redirect()->route('assets.index')->with('status', __('kit.trashed', ['name' => $asset->name]));
    }

    private function statusLabels(): array
    {
        return [
            Asset::STATUS_IN_USE => __('a7.asset_in_use'),
            Asset::STATUS_UNDER_REPAIR => __('a7.asset_under_repair'),
            Asset::STATUS_DISPOSED => __('ui.disposed'),
        ];
    }

    private function formData(?Asset $asset = null): array
    {
        return [
            'categories' => AssetCategory::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $asset?->asset_category_id))->orderBy('name')->pluck('name', 'id'),
            'locations' => AssetLocation::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $asset?->asset_location_id))->orderBy('name')->pluck('name', 'id'),
            'staff' => Staff::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $asset?->assigned_to))->orderBy('full_name')->pluck('full_name', 'id'),
            // "Disposed" is reached only through the Dispose action, which records the date and reason.
            'statuses' => [
                Asset::STATUS_IN_USE => __('a7.asset_in_use'),
                Asset::STATUS_UNDER_REPAIR => __('a7.asset_under_repair'),
            ],
        ];
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        $disposed = $asset?->isDisposed() ?? false;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200',
                new UniqueScoped(Asset::class, 'name', $asset?->id, __('a7.asset_name_taken'))],
            'asset_category_id' => ['required', Rule::exists('asset_categories', 'id')->whereNull('deleted_at')],
            'asset_location_id' => ['nullable', Rule::exists('asset_locations', 'id')->whereNull('deleted_at')],
            'assigned_to' => ['nullable', 'exists:staff,id'],
            'purchase_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:1990-01-01'],
            'purchase_cost' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            // lte:purchase_cost — a salvage value above the purchase cost makes
            // (cost − salvage) / life negative, so depreciation ran backwards
            // and inflated the asset's book value above what was paid for it.
            'salvage_value' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'lte:purchase_cost'],
            'useful_life_years' => ['required', 'integer', 'min:1', 'max:100'],
            'supplier' => ['nullable', 'string', 'max:200'],
            'status' => [$disposed ? 'nullable' : 'required', 'in:'.Asset::STATUS_IN_USE.','.Asset::STATUS_UNDER_REPAIR],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'status.in' => __('a7.status_use_dispose'),
        ]);

        if ($disposed) {
            unset($data['status']);
        }

        $data['salvage_value'] = $data['salvage_value'] ?? 0;

        return $data;
    }
}
