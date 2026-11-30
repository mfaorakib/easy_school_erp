<?php

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemIssue;
use Modules\Inventory\Models\ItemReceive;
use Modules\Inventory\Models\ItemSell;
use Tests\TestCase;

/**
 * Stock receive / issue / sell forms.
 *
 * Found by typing into the real form: a quantity or unit price of
 * 99999999999999 reached the database out of range and died with a 500, and a
 * note longer than the 255-character column did the same ("data too long").
 */
class InventoryLimitsTest extends TestCase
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

    /** @param array<string,mixed> $over */
    private function receive(array $over = []): array
    {
        return $over + ['item_id' => $this->item->id, 'quantity' => 10, 'unit_price' => 25, 'received_on' => date('Y-m-d')];
    }

    public function test_a_normal_receipt_saves(): void
    {
        $this->post('/inventory/receive', $this->receive())->assertSessionHasNoErrors();

        $this->assertSame(1, ItemReceive::count());
    }

    public function test_a_receipt_quantity_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/inventory/receive', $this->receive(['quantity' => 99999999999999]))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, ItemReceive::count());
    }

    public function test_a_receipt_unit_price_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/inventory/receive', $this->receive(['unit_price' => 99999999999999]))
            ->assertSessionHasErrors('unit_price');

        $this->assertSame(0, ItemReceive::count());
    }

    public function test_a_receipt_note_longer_than_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/inventory/receive', $this->receive(['note' => str_repeat('n', 256)]))
            ->assertSessionHasErrors('note');

        $this->assertSame(0, ItemReceive::count());
    }

    public function test_a_note_of_exactly_255_characters_is_accepted(): void
    {
        $this->post('/inventory/receive', $this->receive(['note' => str_repeat('n', 255)]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ItemReceive::count());
    }

    public function test_an_issue_quantity_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/inventory/issue', [
            'item_id' => $this->item->id, 'quantity' => 99999999999999, 'issue_date' => date('Y-m-d'),
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(0, ItemIssue::count());
    }

    public function test_an_issue_note_longer_than_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/inventory/issue', [
            'item_id' => $this->item->id, 'quantity' => 1, 'issue_date' => date('Y-m-d'), 'note' => str_repeat('n', 256),
        ])->assertSessionHasErrors('note');
    }

    public function test_a_sale_with_an_oversized_quantity_price_or_note_is_a_field_error_not_a_500(): void
    {
        $base = ['item_id' => $this->item->id, 'quantity' => 1, 'unit_price' => 10, 'sold_on' => date('Y-m-d')];

        $this->post('/inventory/sell', ['quantity' => 99999999999999] + $base)->assertSessionHasErrors('quantity');
        $this->post('/inventory/sell', ['unit_price' => 99999999999999] + $base)->assertSessionHasErrors('unit_price');
        $this->post('/inventory/sell', ['note' => str_repeat('n', 256)] + $base)->assertSessionHasErrors('note');

        $this->assertSame(0, ItemSell::count());
    }
}
