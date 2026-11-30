<?php

namespace Modules\Asset\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Asset\Models\AssetCategory;
use Tests\TestCase;

/** An oversized purchase cost (decimal 12,2) died with a 500. */
class AssetCostLimitTest extends TestCase
{
    use RefreshDatabase;

    private AssetCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->category = AssetCategory::create(['name' => 'IT', 'is_active' => true]);
    }

    /** @param array<string,mixed> $over */
    private function payload(array $over = []): array
    {
        return $over + [
            'name' => 'Projector', 'asset_category_id' => $this->category->id, 'purchase_date' => date('Y-m-d'),
            'purchase_cost' => 60000, 'useful_life_years' => 5, 'status' => 'in_use',
        ];
    }

    public function test_an_oversized_purchase_cost_is_a_field_error(): void
    {
        $this->post('/assets', $this->payload(['purchase_cost' => 99999999999999]))->assertSessionHasErrors('purchase_cost');
    }

    public function test_a_normal_asset_saves(): void
    {
        $this->post('/assets', $this->payload())->assertSessionHasNoErrors();
    }
}
