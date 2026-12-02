<?php

namespace Modules\Asset\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Asset\Models\Asset;
use Modules\Asset\Models\AssetCategory;
use Modules\Asset\Models\AssetLocation;
use Tests\TestCase;

/** Every index / create / show / edit page of the Asset module renders for a super-admin. */
class AssetSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_asset_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $category = AssetCategory::create(['name' => 'IT', 'is_active' => true]);
        $location = AssetLocation::create(['name' => 'Lab 1', 'is_active' => true]);
        $asset = Asset::create([
            'asset_code' => 'AST-00001', 'name' => 'Projector', 'asset_category_id' => $category->id, 'asset_location_id' => $location->id,
            'purchase_date' => '2026-01-15', 'purchase_cost' => 45000, 'salvage_value' => 5000, 'useful_life_years' => 5, 'status' => 'in_use',
        ]);
        $disposed = Asset::create([
            'asset_code' => 'AST-00002', 'name' => 'Old printer', 'asset_category_id' => $category->id,
            'purchase_date' => '2024-01-15', 'purchase_cost' => 9000, 'useful_life_years' => 3, 'status' => 'disposed',
            'disposed_at' => '2026-02-01', 'disposal_reason' => 'Obsolete',
        ]);

        $pages = [
            route('assets.index'), route('assets.create'), route('assets.show', $asset), route('assets.edit', $asset),
            route('assets.show', $disposed), route('assets.edit', $disposed),
            route('assets.index', ['trashed' => 1]), route('assets.index', ['status' => 'disposed', 'category_id' => $category->id]),
            route('assets.categories.index'), route('assets.categories.create'),
            route('assets.categories.show', $category), route('assets.categories.edit', $category),
            route('assets.locations.index'), route('assets.locations.create'),
            route('assets.locations.show', $location), route('assets.locations.edit', $location),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }
    }
}
