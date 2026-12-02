<?php

namespace Modules\Asset\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Asset\Models\Asset;
use Modules\Asset\Models\AssetCategory;
use Tests\TestCase;

/** QA AS-1 (no "Disposed" at registration, no duplicate names, Delete available) and VAL-1 (number caps). */
class AssetRulesTest extends TestCase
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

    public function test_AS1_an_asset_cannot_be_registered_straight_into_disposed(): void
    {
        $this->post('/assets', $this->payload(['status' => 'disposed']))->assertSessionHasErrors('status');
        $this->assertSame(0, Asset::count());

        $this->post('/assets', $this->payload(['status' => 'under_repair']))->assertSessionHasNoErrors();
        $this->assertSame('under_repair', Asset::first()->status);
    }

    public function test_AS1_two_live_assets_cannot_share_a_name_but_a_trashed_ones_name_is_free(): void
    {
        $this->post('/assets', $this->payload())->assertSessionHasNoErrors();
        $this->post('/assets', $this->payload())->assertSessionHasErrors('name');
        $this->assertSame(1, Asset::count());

        // editing it without renaming is fine
        $a = Asset::first();
        $this->put("/assets/{$a->id}", $this->payload())->assertSessionHasNoErrors();

        // once it is in the Trash the name can be used again ...
        $a->delete();
        $this->post('/assets', $this->payload())->assertSessionHasNoErrors();

        // ... and then the old one cannot be restored on top of it
        $this->post(route('assets.restore', $a->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($a);
    }

    public function test_AS1_disposal_is_its_own_action_with_a_date_and_reason(): void
    {
        $this->post('/assets', $this->payload());
        $a = Asset::first();

        $this->put("/assets/{$a->id}/dispose", ['disposed_at' => date('Y-m-d', strtotime('+1 month')), 'disposal_reason' => 'Broken'])
            ->assertSessionHasErrors('disposed_at');
        $this->put("/assets/{$a->id}/dispose", ['disposed_at' => date('Y-m-d')])->assertSessionHasErrors('disposal_reason');
        $this->assertFalse($a->fresh()->isDisposed());

        $this->put("/assets/{$a->id}/dispose", ['disposed_at' => date('Y-m-d'), 'disposal_reason' => 'Broken beyond repair'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->isDisposed());

        // a second disposal is refused, and editing a disposed asset keeps it disposed
        $this->put("/assets/{$a->id}/dispose", ['disposed_at' => date('Y-m-d'), 'disposal_reason' => 'Again'])->assertSessionHas('error');
        $this->put("/assets/{$a->id}", $this->payload(['name' => 'Projector (old)', 'status' => 'in_use']))->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->isDisposed());
        $this->assertSame('Projector (old)', $a->fresh()->name);
    }

    public function test_AS1_delete_is_offered_on_the_list_and_moves_the_asset_to_the_trash(): void
    {
        $this->post('/assets', $this->payload());
        $a = Asset::first();

        $this->get(route('assets.index'))->assertOk()->assertSee(route('assets.destroy', $a), false);
        $this->delete(route('assets.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);
    }

    public function test_the_register_forms_render(): void
    {
        $this->post('/assets', $this->payload());
        $a = Asset::first();

        foreach ([route('assets.create'), route('assets.edit', $a), route('assets.show', $a)] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_VAL1_every_number_field_has_an_upper_bound(): void
    {
        $this->post('/assets', $this->payload(['purchase_cost' => 99999999999999]))->assertSessionHasErrors('purchase_cost');
        $this->post('/assets', $this->payload(['salvage_value' => 99999999999999, 'purchase_cost' => 99999999999999]))->assertSessionHasErrors('salvage_value');
        $this->post('/assets', $this->payload(['useful_life_years' => 101]))->assertSessionHasErrors('useful_life_years');
        $this->post('/assets', $this->payload(['purchase_date' => '1899-01-01']))->assertSessionHasErrors('purchase_date');
        $this->post('/assets', $this->payload(['purchase_date' => date('Y-m-d', strtotime('+1 year'))]))->assertSessionHasErrors('purchase_date');
        $this->assertSame(0, Asset::count());
    }
}
