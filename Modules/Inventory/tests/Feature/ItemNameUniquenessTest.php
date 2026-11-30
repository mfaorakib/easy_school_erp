<?php

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\Models\Item;
use Tests\TestCase;

/** Found in the browser: the same item name could be created twice, splitting its stock across two rows. */
class ItemNameUniquenessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_second_item_with_the_same_name_is_refused(): void
    {
        $this->post('/inventory/items', ['name' => 'Beaker'])->assertSessionHasNoErrors();
        $this->post('/inventory/items', ['name' => 'Beaker'])->assertSessionHasErrors('name');

        $this->assertSame(1, Item::count());
    }

    public function test_saving_an_item_without_renaming_it_is_fine(): void
    {
        $this->post('/inventory/items', ['name' => 'Beaker']);
        $item = Item::first();

        $this->put("/inventory/items/{$item->id}", ['name' => 'Beaker', 'unit' => 'pcs'])->assertSessionHasNoErrors();
    }

    public function test_a_deleted_items_name_can_be_used_again(): void
    {
        $this->post('/inventory/items', ['name' => 'Beaker']);
        Item::first()->delete();

        $this->post('/inventory/items', ['name' => 'Beaker'])->assertSessionHasNoErrors();
    }
}
