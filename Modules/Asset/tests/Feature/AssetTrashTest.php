<?php

namespace Modules\Asset\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Asset\Models\Asset;
use Modules\Asset\Models\AssetCategory;
use Modules\Asset\Models\AssetLocation;
use Tests\TestCase;

/**
 * The system-wide trash contract (soft delete -> Trash tab -> restore -> delete forever, bulk,
 * serial numbers, permission) for the Asset register, its categories and its locations.
 */
class AssetTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AssetCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
        $this->category = AssetCategory::create(['name' => 'IT', 'is_active' => true]);
    }

    private function asset(int $n = 1): Asset
    {
        return Asset::create([
            'asset_code' => 'AST-9000'.$n, 'name' => "Projector $n", 'asset_category_id' => $this->category->id,
            'purchase_date' => date('Y-m-d'), 'purchase_cost' => 1000, 'salvage_value' => 0,
            'useful_life_years' => 5, 'status' => 'in_use',
        ]);
    }

    /** @param callable(int):Model $make */
    private function assertTrashLifecycle(string $index, string $destroy, string $restore, string $force, string $bulk, string $var, callable $make): void
    {
        [$a, $b, $c] = [$make(1), $make(2), $make(3)];
        $others = $a::count() - 3; // rows that exist for other reasons (e.g. the category made in setUp)

        $this->delete(route($destroy, $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route($index))->assertOk()->assertViewHas($var, fn ($p) => $p->total() === $others + 2);
        $this->get(route($index, ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => $p->total() === 1 && $p->first()->is($a));

        $this->post(route($restore, $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->delete(route($force, $b->id))->assertSessionHas('error');
        $this->assertNotNull($b::find($b->id));
        $b->delete();
        $this->delete(route($force, $b->id))->assertSessionHas('status');
        $this->assertNull($b::withTrashed()->find($b->id));

        $this->post(route($bulk), ['action' => 'delete', 'ids' => [$a->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($c);
        $this->post(route($bulk), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);
        $this->post(route($bulk), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($c::withTrashed()->find($c->id));
        $this->post(route($bulk), ['action' => 'delete'])->assertSessionHasErrors('ids');

        // accountants may view assets but not delete them
        $this->actingAsRole('accountant');
        $this->delete(route($destroy, $a))->assertForbidden();
        $this->post(route($restore, $a->id))->assertForbidden();
        $this->delete(route($force, $a->id))->assertForbidden();
        $this->post(route($bulk), ['action' => 'delete', 'ids' => [$a->id]])->assertForbidden();
        $this->actingAs($this->admin);
    }

    public function test_assets_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('assets.index', 'assets.destroy', 'assets.restore', 'assets.force', 'assets.bulk', 'assets', fn ($i) => $this->asset($i));
    }

    public function test_asset_categories_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('assets.categories.index', 'assets.categories.destroy', 'assets.categories.restore', 'assets.categories.force', 'assets.categories.bulk', 'categories',
            fn ($i) => AssetCategory::create(['name' => "Category $i", 'is_active' => true]));
    }

    public function test_asset_locations_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('assets.locations.index', 'assets.locations.destroy', 'assets.locations.restore', 'assets.locations.force', 'assets.locations.bulk', 'locations',
            fn ($i) => AssetLocation::create(['name' => "Room $i", 'is_active' => true]));
    }

    public function test_a_category_or_location_that_still_has_assets_cannot_be_deleted_single_or_bulk(): void
    {
        $location = AssetLocation::create(['name' => 'Lab', 'is_active' => true]);
        $asset = $this->asset();
        $asset->update(['asset_location_id' => $location->id]);

        $this->delete(route('assets.categories.destroy', $this->category))->assertSessionHas('error');
        $this->delete(route('assets.locations.destroy', $location))->assertSessionHas('error');
        // A guard that refuses a record in a bulk delete skips it and says why (the shared ManagesTrash contract), it is not a form error.
        $this->post(route('assets.categories.bulk'), ['action' => 'delete', 'ids' => [$this->category->id]])->assertSessionHas('error');
        $this->post(route('assets.locations.bulk'), ['action' => 'delete', 'ids' => [$location->id]])->assertSessionHas('error');

        $this->assertNotSoftDeleted($this->category);
        $this->assertNotSoftDeleted($location);
    }

    public function test_the_asset_list_is_paginated_numbered_and_has_view_edit_delete_buttons(): void
    {
        foreach (range(1, 25) as $i) {
            Asset::create([
                'asset_code' => sprintf('AST-%05d', $i), 'name' => sprintf('Desk %02d', $i), 'asset_category_id' => $this->category->id,
                'purchase_date' => date('Y-m-d'), 'purchase_cost' => 100, 'useful_life_years' => 5, 'status' => 'in_use',
            ]);
        }
        $one = Asset::where('name', 'Desk 11')->first();

        $this->get(route('assets.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11–20 of 25')
            ->assertSee('data-label="#">11</td>', false)
            ->assertSee(route('assets.show', $one), false)
            ->assertSee(route('assets.edit', $one), false)
            ->assertSee(route('assets.destroy', $one), false);

        $this->get(route('assets.index', ['q' => 'Desk 07']))->assertOk()->assertSee('Desk 07')->assertDontSee('Desk 08');
    }
}
