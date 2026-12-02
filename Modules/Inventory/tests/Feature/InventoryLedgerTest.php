<?php

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemIssue;
use Modules\Inventory\Models\ItemReceive;
use Modules\Inventory\Models\ItemSell;
use Modules\Inventory\Services\InventoryService;
use Tests\TestCase;

/**
 * Receive / issue / sell are ledger rows: deleting one is a void that reverses stock and the
 * posted Accounting entry, Restore re-applies both, and neither may drive stock below zero.
 * Also the QA date / price / contact rules (M-7, A-3, IN-1).
 */
class InventoryLedgerTest extends TestCase
{
    use RefreshDatabase;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->item = Item::create(['name' => 'Chalk', 'unit' => 'box', 'is_active' => true]);
    }

    private function stock(): int
    {
        return Item::find($this->item->id)->stock;
    }

    private function receive(int $qty = 10, float $price = 25): ItemReceive
    {
        return app(InventoryService::class)->receive([
            'item_id' => $this->item->id, 'quantity' => $qty, 'unit_price' => $price, 'received_on' => date('Y-m-d'),
        ]);
    }

    private function entries(string $source, int $id): int
    {
        return AccountTransaction::allYears()->where('source_module', $source)->where('source_id', $id)->count();
    }

    public function test_deleting_a_receive_reverses_stock_and_the_expense_and_restore_reapplies_them(): void
    {
        $r = $this->receive(10, 25);
        $this->assertSame(10, $this->stock());
        $this->assertSame(1, $this->entries('inventory_receive', $r->id));

        $this->delete(route('inventory.receive.destroy', $r))->assertSessionHas('status');
        $this->assertSoftDeleted($r);
        $this->assertSame(0, $this->stock());
        $this->assertSame(0, $this->entries('inventory_receive', $r->id), 'the purchase expense must be voided');

        $this->get(route('inventory.receive.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('receives', fn ($p) => $p->total() === 1);

        $this->post(route('inventory.receive.restore', $r->id))->assertSessionHas('status');
        $this->assertSame(10, $this->stock());
        $this->assertSame(1, $this->entries('inventory_receive', $r->id));
    }

    public function test_a_receive_whose_stock_was_already_used_cannot_be_deleted(): void
    {
        $r = $this->receive(10);
        app(InventoryService::class)->issue(['item_id' => $this->item->id, 'quantity' => 8, 'issue_date' => date('Y-m-d')]);

        $this->delete(route('inventory.receive.destroy', $r))->assertSessionHas('error');

        $this->assertNotSoftDeleted($r);
        $this->assertSame(2, $this->stock());
    }

    public function test_deleting_a_receive_with_a_return_voids_the_adjustment_too(): void
    {
        $r = $this->receive(10, 10);
        $this->post(route('inventory.receive.adjust', $r), ['return_quantity' => 3, 'reason' => 'damaged'])->assertSessionHas('status');
        $this->assertSame(7, $this->stock());
        $this->assertSame(2, AccountTransaction::count(), 'original + adjustment');

        $this->delete(route('inventory.receive.destroy', $r))->assertSessionHas('status');
        $this->assertSame(0, AccountTransaction::count());
        $this->assertSame(0, $this->stock());

        $this->post(route('inventory.receive.restore', $r->id));
        $this->assertSame(2, AccountTransaction::count());
        $this->assertSame(7, $this->stock());
    }

    public function test_deleting_a_sale_reverses_it_and_restore_reapplies_it_only_if_stock_is_there(): void
    {
        $this->receive(10);
        $s = app(InventoryService::class)->sell([
            'item_id' => $this->item->id, 'quantity' => 5, 'unit_price' => 100, 'sold_on' => date('Y-m-d'),
        ]);
        $this->assertSame(5, $this->stock());
        $this->assertSame(1, $this->entries('inventory_sell', $s->id));

        $this->delete(route('inventory.sell.destroy', $s))->assertSessionHas('status');
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, $this->entries('inventory_sell', $s->id), 'the sale income must be voided');

        $this->post(route('inventory.sell.restore', $s->id))->assertSessionHas('status');
        $this->assertSame(5, $this->stock());
        $this->assertSame(1, $this->entries('inventory_sell', $s->id));

        // trash it again, use the stock elsewhere: restoring would now go below zero
        $this->delete(route('inventory.sell.destroy', $s));
        app(InventoryService::class)->issue(['item_id' => $this->item->id, 'quantity' => 8, 'issue_date' => date('Y-m-d')]);

        $this->post(route('inventory.sell.restore', $s->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($s);
        $this->assertSame(2, $this->stock());
    }

    public function test_deleting_an_issue_gives_stock_back_and_restore_takes_it_again(): void
    {
        $this->receive(10);
        $i = app(InventoryService::class)->issue(['item_id' => $this->item->id, 'quantity' => 4, 'issue_date' => date('Y-m-d')]);
        $this->assertSame(6, $this->stock());

        $this->delete(route('inventory.issue.destroy', $i))->assertSessionHas('status');
        $this->assertSame(10, $this->stock());

        $this->post(route('inventory.issue.restore', $i->id))->assertSessionHas('status');
        $this->assertSame(6, $this->stock());

        $this->delete(route('inventory.issue.destroy', $i));
        app(InventoryService::class)->issue(['item_id' => $this->item->id, 'quantity' => 9, 'issue_date' => date('Y-m-d')]);
        $this->post(route('inventory.issue.restore', $i->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($i);

        // Return still works from the list/detail
        $open = ItemIssue::where('quantity', 9)->first();
        $this->post(route('inventory.issue.return', $open))->assertSessionHas('status');
        $this->assertSame(10, $this->stock());
    }

    public function test_ledger_rows_have_no_bulk_route_and_force_delete_only_works_from_the_trash(): void
    {
        $this->assertFalse(Route::has('inventory.receive.bulk'));

        $r = $this->receive(5);

        $this->delete(route('inventory.receive.force', $r->id))->assertSessionHas('error');
        $this->assertNotNull(ItemReceive::find($r->id));

        $this->delete(route('inventory.receive.destroy', $r));
        $this->delete(route('inventory.receive.force', $r->id))->assertSessionHas('status');
        $this->assertNull(ItemReceive::withTrashed()->find($r->id));
        $this->assertSame(0, $this->stock());
    }

    // ---- QA bugs -------------------------------------------------------------------------

    public function test_M7_A3_a_receive_cannot_be_dated_in_the_future_and_posts_no_expense(): void
    {
        $this->post('/inventory/receive', [
            'item_id' => $this->item->id, 'quantity' => 5, 'unit_price' => 10, 'received_on' => '2030-01-01',
        ])->assertSessionHasErrors('received_on');

        $this->assertSame(0, ItemReceive::count());
        $this->assertSame(0, AccountTransaction::count());

        $this->post('/inventory/receive', [
            'item_id' => $this->item->id, 'quantity' => 5, 'unit_price' => 10, 'received_on' => date('Y-m-d'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, AccountTransaction::count());
    }

    public function test_IN1_issue_and_sell_refuse_future_dates_zero_prices_and_junk_contacts(): void
    {
        $this->receive(20);
        $future = date('Y-m-d', strtotime('+2 years'));

        $this->post('/inventory/issue', ['item_id' => $this->item->id, 'quantity' => 1, 'issue_date' => $future])
            ->assertSessionHasErrors('issue_date');
        $this->assertSame(0, ItemIssue::count());

        $sale = ['item_id' => $this->item->id, 'quantity' => 1, 'unit_price' => 50, 'sold_on' => date('Y-m-d')];

        $this->post('/inventory/sell', ['sold_on' => $future] + $sale)->assertSessionHasErrors('sold_on');
        $this->post('/inventory/sell', ['unit_price' => 0] + $sale)->assertSessionHasErrors('unit_price');
        $this->post('/inventory/sell', ['unit_price' => ''] + $sale)->assertSessionHasErrors('unit_price');
        $this->post('/inventory/sell', ['buyer_name' => 'Walk-in', 'buyer_contact' => 'abc'] + $sale)->assertSessionHasErrors('buyer_contact');
        $this->assertSame(0, ItemSell::count());

        $this->post('/inventory/sell', ['buyer_name' => 'Walk-in', 'buyer_contact' => '+8801700000000'] + $sale)->assertSessionHasNoErrors();
        $this->assertSame(1, ItemSell::count());
    }

    public function test_VAL1_number_fields_are_capped(): void
    {
        $r = $this->receive(10);
        $this->post(route('inventory.receive.adjust', $r), ['return_quantity' => 99999999999, 'reason' => 'x'])->assertSessionHasErrors('return_quantity');
        $this->post('/inventory/sell', [
            'item_id' => $this->item->id, 'quantity' => 1, 'unit_price' => 99999999999, 'sold_on' => date('Y-m-d'),
        ])->assertSessionHasErrors('unit_price');
    }

    public function test_M11_the_inline_form_pages_exist(): void
    {
        $this->get('/inventory/receive/create')->assertOk();
        $this->get('/inventory/issue/create')->assertOk();
        $this->get('/inventory/sell/create')->assertOk();
    }

    public function test_the_restricted_edit_changes_only_the_descriptive_fields(): void
    {
        $r = $this->receive(10, 25);

        $this->put(route('inventory.receive.update', $r), ['note' => 'Delivered late', 'quantity' => 999, 'unit_price' => 1, 'received_on' => '2001-01-01'])
            ->assertSessionHasNoErrors();

        $r = $r->fresh();
        $this->assertSame('Delivered late', $r->note);
        $this->assertSame(10, (int) $r->quantity);
        $this->assertSame('25.00', (string) $r->unit_price);
        $this->assertSame(date('Y-m-d'), $r->received_on->toDateString());
    }
}
