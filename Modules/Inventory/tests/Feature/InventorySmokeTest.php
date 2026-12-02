<?php

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemCategory;
use Modules\Inventory\Models\ItemStore;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Services\InventoryService;
use Tests\TestCase;

/** Every index / create / show / edit page of the Inventory module renders for a super-admin (Blade errors are otherwise invisible). */
class InventorySmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_inventory_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $category = ItemCategory::create(['name' => 'Stationery', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'ACME Traders', 'phone' => '01700000000', 'is_active' => true]);
        $store = ItemStore::create(['name' => 'Main store', 'code' => 'MS', 'is_active' => true]);
        $item = Item::create(['name' => 'Chalk', 'unit' => 'box', 'item_category_id' => $category->id, 'is_active' => true]);

        $svc = app(InventoryService::class);
        $receive = $svc->receive(['item_id' => $item->id, 'item_store_id' => $store->id, 'supplier_id' => $supplier->id, 'quantity' => 20, 'unit_price' => 15, 'received_on' => date('Y-m-d')]);
        $issue = $svc->issue(['item_id' => $item->id, 'item_store_id' => $store->id, 'quantity' => 2, 'issue_date' => date('Y-m-d')]);
        $sell = $svc->sell(['item_id' => $item->id, 'buyer_name' => 'Walk-in', 'quantity' => 3, 'unit_price' => 30, 'sold_on' => date('Y-m-d')]);

        $pages = [
            route('inventory.categories.index'), route('inventory.categories.create'),
            route('inventory.categories.show', $category), route('inventory.categories.edit', $category),
            route('inventory.suppliers.index'), route('inventory.suppliers.create'),
            route('inventory.suppliers.show', $supplier), route('inventory.suppliers.edit', $supplier),
            route('inventory.stores.index'), route('inventory.stores.create'),
            route('inventory.stores.show', $store), route('inventory.stores.edit', $store),
            route('inventory.items.index'), route('inventory.items.create'),
            route('inventory.items.show', $item), route('inventory.items.edit', $item),
            route('inventory.receive.index'), route('inventory.receive.create'),
            route('inventory.receive.show', $receive), route('inventory.receive.edit', $receive),
            route('inventory.receive.voucher', $receive),
            route('inventory.issue.index'), route('inventory.issue.create'),
            route('inventory.issue.show', $issue), route('inventory.issue.edit', $issue),
            route('inventory.sell.index'), route('inventory.sell.create'),
            route('inventory.sell.show', $sell), route('inventory.sell.edit', $sell),
            route('inventory.sell.voucher', $sell),
            // the Trash tab and a filtered list render too
            route('inventory.items.index', ['trashed' => 1]), route('inventory.receive.index', ['trashed' => 1]),
            route('inventory.issue.index', ['status' => 'open', 'item_id' => $item->id]),
            route('inventory.sell.index', ['from' => date('Y-m-d'), 'to' => date('Y-m-d')]),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        // the list rows carry the View / Edit / Delete buttons the owner asked for
        $this->get(route('inventory.items.index'))
            ->assertSee(route('inventory.items.show', $item), false)
            ->assertSee(route('inventory.items.edit', $item), false)
            ->assertSee(route('inventory.items.destroy', $item), false);
    }
}
