<?php

namespace Modules\Inventory\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemCategory;
use Modules\Inventory\Models\ItemStore;
use Modules\Inventory\Models\Supplier;
use Tests\TestCase;

/**
 * The system-wide trash contract (soft delete -> Trash tab -> restore -> delete forever, bulk,
 * serial numbers over pages, permission) for the Inventory master data. Same shape as
 * Modules/Fees FeeGroupTrashTest, one resource per test so a failure names the resource.
 */
class InventoryTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
    }

    /**
     * @param  string  $route  route prefix, e.g. "inventory.items"
     * @param  string  $var  the paginator the index view receives
     * @param  callable(int):Model  $make  builds the n-th record
     */
    private function assertTrashLifecycle(string $route, string $var, callable $make): void
    {
        [$a, $b, $c] = [$make(1), $make(2), $make(3)];

        // delete -> only in the Trash tab
        $this->delete(route("$route.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$route.index"))->assertOk()->assertViewHas($var, fn ($p) => $p->total() === 2);
        $this->get(route("$route.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => $p->total() === 1 && $p->first()->is($a));

        // restore
        $this->post(route("$route.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        // delete forever works only on a trashed row
        $this->delete(route("$route.force", $b->id))->assertSessionHas('error');
        $this->assertNotNull($b::find($b->id));
        $b->delete();
        $this->delete(route("$route.force", $b->id))->assertSessionHas('status');
        $this->assertNull($b::withTrashed()->find($b->id));

        // bulk delete / restore / force
        $this->post(route("$route.bulk"), ['action' => 'delete', 'ids' => [$a->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($c);
        $this->post(route("$route.bulk"), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);
        $this->post(route("$route.bulk"), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($c::withTrashed()->find($c->id));
        $this->post(route("$route.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');

        // a user without the delete permission is refused everywhere
        $this->actingAsRole('librarian');
        $this->delete(route("$route.destroy", $a))->assertForbidden();
        $this->post(route("$route.restore", $a->id))->assertForbidden();
        $this->delete(route("$route.force", $a->id))->assertForbidden();
        $this->post(route("$route.bulk"), ['action' => 'delete', 'ids' => [$a->id]])->assertForbidden();
    }

    public function test_item_categories_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('inventory.categories', 'categories', fn ($i) => ItemCategory::create(['name' => "Category $i", 'is_active' => true]));
    }

    public function test_suppliers_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('inventory.suppliers', 'suppliers', fn ($i) => Supplier::create(['name' => "Supplier $i", 'is_active' => true]));
    }

    public function test_stores_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('inventory.stores', 'stores', fn ($i) => ItemStore::create(['name' => "Store $i", 'is_active' => true]));
    }

    public function test_items_follow_the_trash_contract_and_a_name_cannot_be_duplicated_by_restoring(): void
    {
        $this->assertTrashLifecycle('inventory.items', 'items', fn ($i) => Item::create(['name' => "Item $i", 'is_active' => true]));

        $this->actingAs($this->admin);

        // Restoring must not bring back a second item with a name that has been re-used since.
        $old = Item::create(['name' => 'Beaker', 'is_active' => true]);
        $old->delete();
        Item::create(['name' => 'Beaker', 'is_active' => true]);

        $this->post(route('inventory.items.restore', $old->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($old);
    }

    public function test_lists_are_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            Item::create(['name' => sprintf('Gadget %02d', $i), 'is_active' => true]);
        }

        $this->get(route('inventory.items.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Gadget 11')
            ->assertDontSee('Gadget 01')
            ->assertSee('Showing 11–20 of 25')
            ->assertSee('data-label="#">11</td>', false);

        $this->get(route('inventory.items.index', ['q' => 'Gadget 07']))
            ->assertOk()->assertSee('Gadget 07')->assertDontSee('Gadget 08');
    }
}
