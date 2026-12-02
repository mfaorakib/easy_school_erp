<?php

namespace Modules\Fees\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Support\PermissionRegistry;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\StudentFineService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * `fees.fines.manage` and `fees.discounts.apply`: imposing / adjusting / waiving a student fine, and reducing a
 * student's fee, used to ride on `fees.collect` (the right to take money), so a school could not give a teacher
 * just these. They are separate rights now; collecting money and voiding receipts stay out of reach of them.
 */
class FineAndDiscountRightsTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        // Whoever builds the fixtures (a student, a fee, a payment) is an admin; each test then signs in as the user it is about.
        $builder = User::create(['name' => 'Builder', 'username' => 'builder', 'password' => bcrypt('x'), 'is_active' => true]);
        $builder->assignRole('super-admin');
        $this->actingAs($builder);
    }

    /** A signed-in user holding exactly these permissions (no role). */
    private function actingWith(array $permissions): User
    {
        $user = User::create(['name' => 'Staff '.(++$this->seq), 'username' => 'staff'.$this->seq, 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }

    // --------------------------------------------------------------------- the vocabulary

    public function test_the_registry_lists_both_rights_and_the_old_attach_name_is_gone(): void
    {
        $all = collect(PermissionRegistry::all())->collapse()->all();

        foreach (['fees.fines.manage', 'fees.discounts.apply'] as $key) {
            $this->assertArrayHasKey($key, $all);
            $this->assertNotSame('', trim($all[$key]));
        }
        $this->assertArrayNotHasKey('fees.discounts.attach', $all, 'replaced by fees.discounts.apply');
    }

    public function test_default_roles_accountant_and_admins_hold_both_and_a_teacher_holds_neither(): void
    {
        foreach (['super-admin', 'admin', 'accountant'] as $role) {
            $user = $this->actingAsRole($role);
            $this->assertTrue($user->can('fees.fines.manage'), "$role fines.manage");
            $this->assertTrue($user->can('fees.discounts.apply'), "$role discounts.apply");
        }

        $teacher = $this->actingAsRole('teacher');
        $this->assertFalse($teacher->can('fees.fines.manage'));
        $this->assertFalse($teacher->can('fees.discounts.apply'));
        $this->assertFalse($teacher->can('fees.collect'));
        $this->get(route('fees.fines.index'))->assertForbidden();
    }

    // --------------------------------------------------------------------- fines

    public function test_fines_manage_with_fees_view_can_impose_adjust_and_waive_a_fine_but_not_collect_or_void(): void
    {
        $student = $this->student('Fined Kid');
        $paying = $this->assignment(1000, $student);
        $payment = $this->pay($paying, 300);

        $this->actingWith(['fees.view', 'fees.fines.manage']);

        // the screens
        $this->get(route('fees.fines.index'))->assertOk()->assertSee(route('fees.fines.store'), false);
        $this->get(route('fees.collect.index', ['student_id' => $student->id]))->assertOk();

        // impose
        $this->post(route('fees.fines.store'), ['student_id' => $student->id, 'reason' => 'Fighting', 'amount' => 80])->assertSessionHasNoErrors();
        $fine = StudentFine::where('student_id', $student->id)->firstOrFail();
        $this->assertNotNull($fine->imposed_by);

        // adjust
        $this->get(route('fees.fines.edit', $fine))->assertOk();
        $this->put(route('fees.fines.update', $fine), ['reason' => 'Fighting (adjusted)', 'amount' => 40, 'fine_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('40.00', $fine->fresh()->amount);

        // waive
        $this->get(route('fees.fines.show', $fine))->assertOk()->assertSee(route('fees.fines.waive', $fine), false);
        $this->post(route('fees.fines.waive', $fine), ['reason' => 'Apologised'])->assertSessionHasNoErrors();
        $this->assertSame('waived', $fine->fresh()->status());

        // trash and restore a pending / waived fine
        $other = $this->fine($student, 25);
        $this->delete(route('fees.fines.destroy', $other))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($other);
        $this->post(route('fees.fines.restore', $other->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($other);

        // ...but no money: collecting a fee or a fine, voiding a receipt, refunding, un-assigning
        $this->post(route('fees.fines.collect', $other))->assertForbidden();
        $this->assertFalse($other->fresh()->is_collected);
        $this->post(route('fees.collect.pay'), ['fee_assignment_id' => $paying->id, 'amount' => 100, 'method' => 'Cash', 'paid_on' => date('Y-m-d')])->assertForbidden();
        $this->delete(route('fees.payments.destroy', $payment), ['reason' => 'x'])->assertForbidden();
        $this->assertNotSoftDeleted($payment);
        $this->assertSame(1, FeePayment::count());
    }

    public function test_the_fines_screen_of_a_fines_only_user_has_no_collect_buttons(): void
    {
        $fine = $this->fine(null, 50);
        $this->actingWith(['fees.view', 'fees.fines.manage']);

        $this->get(route('fees.fines.index'))->assertOk()
            ->assertDontSee(route('fees.fines.collect', $fine), false)
            ->assertSee(route('fees.fines.edit', $fine), false);
        $this->get(route('fees.fines.show', $fine))->assertOk()
            ->assertDontSee(route('fees.fines.collect', $fine), false)
            ->assertSee(route('fees.fines.waive', $fine), false);
    }

    public function test_collect_alone_no_longer_lets_someone_impose_adjust_or_waive_a_fine(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 50);
        $this->actingWith(['fees.view', 'fees.collect']);

        $this->post(route('fees.fines.store'), ['student_id' => $student->id, 'reason' => 'x', 'amount' => 5])->assertForbidden();
        $this->get(route('fees.fines.edit', $fine))->assertForbidden();
        $this->put(route('fees.fines.update', $fine), ['reason' => 'x', 'amount' => 5])->assertForbidden();
        $this->post(route('fees.fines.waive', $fine), ['reason' => 'x'])->assertForbidden();
        $this->delete(route('fees.fines.destroy', $fine))->assertForbidden();
        $this->assertSame('pending', $fine->fresh()->status());

        // it still takes the money
        $this->post(route('fees.fines.collect', $fine))->assertSessionHas('status');
        $this->assertTrue($fine->fresh()->is_collected);
    }

    public function test_a_collected_fine_is_part_of_the_books_so_only_a_collector_can_delete_or_restore_it(): void
    {
        $fine = $this->fine(null, 50);
        $this->actingAsRole('super-admin');
        $this->post(route('fees.fines.collect', $fine))->assertSessionHas('status');
        $pending = $this->fine(null, 20);

        $this->actingWith(['fees.view', 'fees.fines.manage']);
        $this->delete(route('fees.fines.destroy', $fine))->assertForbidden();
        $this->assertNotSoftDeleted($fine);
        $this->get(route('fees.fines.index'))->assertOk()->assertDontSee('action="'.route('fees.fines.destroy', $fine).'"', false);

        // bulk: the pending one goes, the collected one is left alone
        $this->post(route('fees.fines.bulk'), ['action' => 'delete', 'ids' => [$fine->id, $pending->id]])->assertSessionHas('error');
        $this->assertNotSoftDeleted($fine);
        $this->assertSoftDeleted($pending);
        $this->post(route('fees.fines.bulk'), ['action' => 'delete', 'ids' => [$fine->id]])->assertSessionHas('error');
        $this->assertNotSoftDeleted($fine);

        // a collector may
        $this->actingWith(['fees.view', 'fees.fines.manage', 'fees.collect']);
        $this->delete(route('fees.fines.destroy', $fine))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($fine);

        $this->actingWith(['fees.view', 'fees.fines.manage']);
        $this->post(route('fees.fines.restore', $fine->id))->assertForbidden();
        $this->delete(route('fees.fines.force', $fine->id))->assertForbidden();
        $this->assertSoftDeleted($fine);
    }

    // --------------------------------------------------------------------- discounts

    public function test_discounts_apply_with_fees_view_can_reach_the_ledger_and_reduce_a_fee_but_not_collect(): void
    {
        $student = $this->student('Reduced Kid');
        $a = $this->assignment(1000, $student);
        $d = $this->discount(['name' => 'Staff child', 'amount_type' => 'fixed', 'amount' => 200]);
        $payment = $this->pay($a, 100);

        $this->actingWith(['fees.view', 'fees.discounts.apply']);

        // the ledger page: they can pick the fee, see the discount card, but there is no payment form
        $page = $this->get(route('fees.collect.index', ['student_id' => $student->id, 'assignment_id' => $a->id]))->assertOk();
        $page->assertSee(route('fees.assignments.discounts.attach', $a), false)
            ->assertSee(__('p12.reduce_fee'))
            ->assertDontSee('name="idempotency_key"', false)   // only the payment form carries it
            ->assertDontSee(__('a4.collect_payment'));

        $this->post(route('fees.assignments.discounts.attach', $a), ['fee_discount_id' => $d->id, 'reason' => 'Staff child'])->assertSessionHasNoErrors();
        $this->assertSame(800.0, app(\Modules\Fees\Services\FeeService::class)->balance($a->fresh())['net']);

        $this->delete(route('fees.assignments.discounts.detach', [$a, $d]))->assertSessionHasNoErrors();
        $this->assertSame(1000.0, app(\Modules\Fees\Services\FeeService::class)->balance($a->fresh())['net']);

        // no money
        $this->post(route('fees.collect.pay'), ['fee_assignment_id' => $a->id, 'amount' => 100, 'method' => 'Cash', 'paid_on' => date('Y-m-d')])->assertForbidden();
        $this->delete(route('fees.payments.destroy', $payment), ['reason' => 'x'])->assertForbidden();
        // and not fines
        $this->post(route('fees.fines.store'), ['student_id' => $student->id, 'reason' => 'x', 'amount' => 5])->assertForbidden();
    }

    public function test_collect_alone_cannot_apply_or_remove_a_discount(): void
    {
        $a = $this->assignment(1000);
        $d = $this->discount();
        $this->actingWith(['fees.view', 'fees.collect']);

        $this->post(route('fees.assignments.discounts.attach', $a), ['fee_discount_id' => $d->id, 'reason' => 'x'])->assertForbidden();
        $this->delete(route('fees.assignments.discounts.detach', [$a, $d]))->assertForbidden();
        $this->get(route('fees.collect.index', ['student_id' => $a->student_id]))->assertOk()
            ->assertDontSee(route('fees.assignments.discounts.attach', $a), false);
    }

    public function test_without_fees_view_the_ledger_stays_closed_even_with_the_new_rights(): void
    {
        $a = $this->assignment(1000);
        $this->actingWith(['fees.fines.manage', 'fees.discounts.apply']);

        $this->get(route('fees.collect.index', ['student_id' => $a->student_id]))->assertForbidden();
        $this->get(route('fees.fines.index'))->assertForbidden();
    }

    public function test_a_collector_with_every_right_keeps_collecting_fines_and_fees(): void
    {
        $a = $this->assignment(1000);
        $this->actingAsRole('accountant');

        $this->post(route('fees.collect.pay'), ['fee_assignment_id' => $a->id, 'amount' => 100, 'method' => 'Cash', 'paid_on' => date('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertSame(1, FeePayment::count());

        $fine = app(StudentFineService::class)->impose($a->student, 'Late', 10);
        $this->post(route('fees.fines.collect', $fine))->assertSessionHas('status');
    }
}
