<?php

namespace Modules\Fees\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Tests\Support\FeesFixtures;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Voiding (deleting) a fee payment takes money back out of the books, so it has its own
 * permission, `fees.void`. It used to ride on `fees.masters.delete`, the delete of the fee
 * STRUCTURE (groups, types, masters), which an accountant never held: they could collect a
 * fee but never void a mistaken receipt, while anyone who could delete a fee group could.
 */
class FeeVoidPermissionTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    /** A signed-in user holding exactly these permissions (no role). */
    private function actingWith(array $permissions): User
    {
        $user = User::create(['name' => 'Cashier '.(++$this->seq), 'username' => 'cashier'.$this->seq, 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }

    private function payment(): FeePayment
    {
        $this->actingAsRole('super-admin');

        return $this->pay($this->assignment(1000), 400);
    }

    public function test_an_accountant_can_void_restore_and_delete_a_payment_for_good(): void
    {
        $p = $this->payment();
        $this->actingAsRole('accountant');   // fees.void is one of its defaults

        $this->get(route('fees.payments.index'))->assertOk()->assertSee('action="'.route('fees.payments.destroy', $p).'"', false);
        $this->get(route('fees.payments.receipt', $p))->assertOk()->assertSee(__('a4.void_payment_hint'));

        $this->delete(route('fees.payments.destroy', $p), ['reason' => 'typed twice'])->assertRedirect(route('fees.payments.index'));
        $this->assertSoftDeleted($p);

        $this->post(route('fees.payments.restore', $p->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($p);

        $this->post(route('fees.payments.bulk'), ['action' => 'delete', 'ids' => [$p->id]])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($p);

        $this->delete(route('fees.payments.force', $p->id))->assertSessionHas('status');
        $this->assertNull(FeePayment::withTrashed()->find($p->id));
    }

    public function test_deleting_the_fee_structure_is_not_enough_to_void_a_payment(): void
    {
        $p = $this->payment();
        $this->actingWith(['fees.view', 'fees.masters.view', 'fees.masters.delete']);   // can delete groups/types/masters, but not void

        $this->get(route('fees.payments.index'))->assertOk()->assertDontSee('action="'.route('fees.payments.destroy', $p).'"', false);
        $this->get(route('fees.payments.receipt', $p))->assertOk()->assertDontSee(__('a4.void_payment_hint'));

        $this->delete(route('fees.payments.destroy', $p), ['reason' => 'x'])->assertForbidden();
        $this->post(route('fees.payments.restore', $p->id))->assertForbidden();
        $this->delete(route('fees.payments.force', $p->id))->assertForbidden();
        $this->post(route('fees.payments.bulk'), ['action' => 'delete', 'ids' => [$p->id]])->assertForbidden();
        $this->assertNotSoftDeleted($p);
    }

    public function test_a_collector_without_fees_void_cannot_void_but_fees_void_alone_can(): void
    {
        $p = $this->payment();

        $this->actingWith(['fees.view', 'fees.collect']);
        $this->delete(route('fees.payments.destroy', $p), ['reason' => 'x'])->assertForbidden();
        $this->assertNotSoftDeleted($p);

        $this->actingWith(['fees.view', 'fees.void']);   // no fees.masters.delete at all
        $this->delete(route('fees.payments.destroy', $p), ['reason' => 'mistake'])->assertRedirect(route('fees.payments.index'));
        $this->assertSoftDeleted($p);
    }

    public function test_a_teacher_cannot_void_a_payment_and_does_not_hold_the_permission(): void
    {
        $p = $this->payment();
        $this->actingAsRole('teacher');

        $this->delete(route('fees.payments.destroy', $p))->assertForbidden();
        $this->assertFalse(User::where('username', 'teacher-tester')->first()->can('fees.void'));
    }
}
