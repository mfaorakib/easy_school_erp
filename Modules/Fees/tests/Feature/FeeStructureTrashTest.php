<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/** Fee types, discounts, the fee structure and assignments: trash lifecycle, guards, and QA F-3 / DC-1. */
class FeeStructureTrashTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_fee_type_trash_lifecycle_search_pagination_and_permissions(): void
    {
        foreach (range(1, 12) as $i) {
            FeeType::create(['name' => sprintf('Type %02d', $i), 'is_active' => true]);
        }
        $t = FeeType::where('name', 'Type 01')->first();

        $this->get(route('fees.types.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–12 of 12')->assertDontSee('Type 01');
        $this->get(route('fees.types.index', ['q' => 'Type 07']))->assertSee('Type 07')->assertDontSee('Type 08');

        $this->delete(route('fees.types.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);
        $this->get(route('fees.types.index', ['trashed' => 1]))->assertViewHas('types', fn ($p) => $p->total() === 1);

        $this->post(route('fees.types.restore', $t->id));
        $this->assertNotSoftDeleted($t);

        $this->delete(route('fees.types.force', $t->id))->assertSessionHas('error');   // live: refused
        $this->post(route('fees.types.bulk'), ['action' => 'delete', 'ids' => [$t->id]]);
        $this->post(route('fees.types.bulk'), ['action' => 'force', 'ids' => [$t->id]]);
        $this->assertNull(FeeType::withTrashed()->find($t->id));

        $this->post(route('fees.types.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');

        $this->actingAsRole('teacher');
        $this->delete(route('fees.types.destroy', FeeType::first()))->assertForbidden();
    }

    public function test_a_fee_type_or_group_with_fees_is_never_deleted_or_force_deleted(): void
    {
        $m = $this->master(500);

        $this->delete(route('fees.types.destroy', $m->type))->assertSessionHas('error');
        $this->delete(route('fees.groups.destroy', $m->group))->assertSessionHas('error');
        $this->assertNotSoftDeleted($m->type);
        $this->assertNotSoftDeleted($m->group);

        // force delete would cascade through fee_masters -> assignments -> payments at the database
        $m->type->forceFill(['deleted_at' => now()])->saveQuietly();
        $this->delete(route('fees.types.force', $m->type_id ?? $m->fee_type_id))->assertSessionHas('error');
        $this->assertNotNull(FeeMaster::find($m->id));
    }

    public function test_dc1_discount_rules(): void
    {
        $ok = ['name' => 'Merit', 'code' => 'MER10', 'amount_type' => 'percentage', 'amount' => 10];

        $this->post(route('fees.discounts.store'), $ok)->assertSessionHasNoErrors();
        $this->post(route('fees.discounts.store'), ['amount' => 150, 'code' => 'X1'] + $ok)->assertSessionHasErrors('amount');
        $this->post(route('fees.discounts.store'), ['amount' => 0, 'code' => 'X2'] + $ok)->assertSessionHasErrors('amount');
        $this->post(route('fees.discounts.store'), ['amount_type' => 'fixed', 'amount' => '99999999999', 'code' => 'X3'] + $ok)->assertSessionHasErrors('amount');
        $this->post(route('fees.discounts.store'), $ok)->assertSessionHasErrors('code');   // duplicate code
        $this->post(route('fees.discounts.store'), ['amount_type' => 'fixed', 'amount' => 500, 'code' => 'FIX'] + $ok)->assertSessionHasNoErrors();

        $this->assertSame(2, FeeDiscount::count());

        $d = FeeDiscount::where('code', 'MER10')->first();
        $this->put(route('fees.discounts.update', $d), $ok)->assertSessionHasNoErrors();   // own code is fine
    }

    public function test_a_discount_applied_to_a_fee_cannot_be_deleted_but_an_unused_one_follows_the_trash_lifecycle(): void
    {
        $a = $this->assignment(1000);
        $used = $this->discount(['name' => 'Used']);
        app(\Modules\Fees\Services\FeeService::class)->attachDiscount($a, $used, 'sibling', auth()->user());
        $free = $this->discount(['name' => 'Free', 'code' => 'F']);

        $this->delete(route('fees.discounts.destroy', $used))->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);

        $this->delete(route('fees.discounts.destroy', $free));
        $this->assertSoftDeleted($free);
        $this->post(route('fees.discounts.restore', $free->id));
        $this->assertNotSoftDeleted($free);
        $this->delete(route('fees.discounts.destroy', $free));
        $this->delete(route('fees.discounts.force', $free->id));
        $this->assertNull(FeeDiscount::withTrashed()->find($free->id));
    }

    public function test_f3_a_fee_cannot_be_defined_twice_even_if_the_first_is_in_the_trash(): void
    {
        $m = $this->master(500);
        $payload = ['fee_group_id' => $m->fee_group_id, 'fee_type_id' => $m->fee_type_id, 'class_id' => $m->class_id,
            'amount' => 700, 'fine_type' => 'none'];

        $this->post(route('fees.masters.store'), $payload)->assertSessionHasErrors('fee_type_id');

        $this->delete(route('fees.masters.destroy', $m));
        $this->post(route('fees.masters.store'), $payload)->assertSessionHasErrors('fee_type_id');   // the trashed one still counts

        $this->post(route('fees.masters.restore', $m->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($m);
    }

    public function test_deleting_a_fee_trashes_its_assignments_and_restore_brings_them_back(): void
    {
        $a = $this->assignment(500);
        $m = $a->master;

        $this->delete(route('fees.masters.destroy', $m))->assertSessionHas('status');
        $this->assertSoftDeleted($m);
        $this->assertSoftDeleted($a);

        $this->post(route('fees.masters.restore', $m->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($m);
        $this->assertNotSoftDeleted($a);

        // the whole fee is force-deletable once trashed, because nothing was ever paid on it
        $this->delete(route('fees.masters.destroy', $m));
        $this->delete(route('fees.masters.force', $m->id))->assertSessionHas('status');
        $this->assertNull(FeeMaster::withTrashed()->find($m->id));
    }

    public function test_a_fee_with_payments_cannot_be_deleted_and_neither_can_its_assignment(): void
    {
        $a = $this->assignment(500);
        $this->pay($a, 100);

        $this->delete(route('fees.masters.destroy', $a->master))->assertSessionHas('error');
        $this->delete(route('fees.assignments.destroy', $a))->assertSessionHas('error');
        $this->post(route('fees.masters.bulk'), ['action' => 'delete', 'ids' => [$a->fee_master_id]])->assertSessionHas('error');

        $this->assertNotSoftDeleted($a->master);
        $this->assertNotSoftDeleted($a);
    }

    public function test_an_unassigned_fee_can_be_assigned_again_without_a_unique_index_error(): void
    {
        $a = $this->assignment(500);

        $this->delete(route('fees.assignments.destroy', $a));
        $this->assertSoftDeleted($a);
        $this->get(route('fees.assignments.index', ['trashed' => 1]))->assertViewHas('assignments', fn ($p) => $p->total() === 1);

        $this->post(route('fees.assign.store'), ['fee_master_id' => $a->fee_master_id])->assertSessionHas('status');
        $this->assertNotSoftDeleted($a);
        $this->assertSame(1, FeeAssignment::withTrashed()->where('fee_master_id', $a->fee_master_id)->count());
    }

    public function test_rc1_the_receipt_colour_must_be_hex_and_never_reaches_the_css_otherwise(): void
    {
        $this->put(route('fees.receiptTemplate.update'), ['accent_color' => 'red;}body{display:none'])->assertSessionHasErrors('accent_color');
        $this->put(route('fees.receiptTemplate.update'), ['accent_color' => '#12ab34'])->assertSessionHasNoErrors();
        $this->assertSame('#12ab34', \Modules\Fees\Models\FeeReceiptTemplate::current()->accent());

        // a bad value that was stored before the form checked it is neutralised on the way out
        \Modules\Fees\Models\FeeReceiptTemplate::current()->forceFill(['accent_color' => 'red;}'])->save();
        $this->assertSame('#0f766e', \Modules\Fees\Models\FeeReceiptTemplate::current()->accent());

        $p = $this->pay($this->assignment(500), 100);
        $this->get(route('fees.payments.receipt', $p))->assertOk()->assertDontSee('red;}', false);
    }
}
