<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Models\AccountTransaction;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffSalary;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/**
 * Soft delete -> Trash tab -> restore -> delete forever for the payroll resources,
 * with the rules that keep money rows honest: a paid payslip is never deleted, and
 * deleting an approved advance takes the expense it posted out of the books too.
 */
class PayrollTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private int $seq = 0;

    private function staff(string $name = 'Rahim'): Staff
    {
        $user = User::create(['name' => $name, 'username' => strtolower($name).(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create(['user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'basic_salary' => 20000, 'is_active' => true]);
    }

    private function template(string $name = 'Scale', float $basic = 20000): SalaryTemplate
    {
        return SalaryTemplate::create(['name' => $name, 'basic_salary' => $basic, 'is_active' => true]);
    }

    private function payslip(?Staff $staff = null, string $period = '2026-01'): Payslip
    {
        $staff ??= $this->staff();
        $template = SalaryTemplate::first() ?? $this->template();
        app(PayrollService::class)->assignTemplate($staff->id, $template->id);

        return app(PayrollService::class)->generateFor($staff->id, $period);
    }

    // --------------------------------------------------------------- templates

    public function test_a_template_goes_to_the_trash_and_comes_back_and_is_deleted_for_good_from_there(): void
    {
        $t = $this->template();

        $this->delete(route('payroll.templates.force', $t->id))->assertSessionHas('error');
        $this->delete(route('payroll.templates.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);

        $this->get(route('payroll.templates.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('templates', fn ($p) => $p->total() === 1);

        $this->post(route('payroll.templates.restore', $t->id));
        $this->assertNotSoftDeleted($t);

        $t->delete();
        $this->delete(route('payroll.templates.force', $t->id))->assertSessionHas('status');
        $this->assertNull(SalaryTemplate::withTrashed()->find($t->id));
    }

    public function test_a_template_that_staff_are_paid_by_cannot_be_deleted_singly_or_in_bulk(): void
    {
        $used = $this->template('Used');
        $free = $this->template('Free');
        app(PayrollService::class)->assignTemplate($this->staff()->id, $used->id);

        $this->delete(route('payroll.templates.destroy', $used))->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);

        $this->post(route('payroll.templates.bulk'), ['action' => 'delete', 'ids' => [$used->id, $free->id]])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($free);
    }

    public function test_the_template_list_is_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->template(sprintf('Grade %02d', $i));
        }

        $this->get(route('payroll.templates.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Grade 11')->assertDontSee('Grade 01')->assertSee('Showing 11–20 of 25');
        $this->get(route('payroll.templates.index', ['q' => 'Grade 07']))->assertOk()->assertSee('Grade 07')->assertDontSee('Grade 08');
    }

    // ------------------------------------------------------- staff assignments

    public function test_an_assignment_can_be_removed_and_made_again_without_a_unique_index_clash(): void
    {
        $staff = $this->staff();
        $template = $this->template();

        $this->post(route('payroll.staff.store'), ['staff_id' => $staff->id, 'salary_template_id' => $template->id])->assertSessionHasNoErrors();
        $assignment = StaffSalary::where('staff_id', $staff->id)->firstOrFail();

        $this->delete(route('payroll.staff.destroy', $assignment))->assertRedirect();
        $this->assertSoftDeleted($assignment);

        // Assigning again brings the old row back (staff_id is unique, trash included).
        $other = $this->template('Other');
        $this->post(route('payroll.staff.store'), ['staff_id' => $staff->id, 'salary_template_id' => $other->id])->assertSessionHasNoErrors();

        $this->assertSame(1, StaffSalary::withTrashed()->where('staff_id', $staff->id)->count());
        $this->assertSame($other->id, StaffSalary::where('staff_id', $staff->id)->first()->salary_template_id);
    }

    public function test_a_trashed_assignment_restores_and_deletes_forever(): void
    {
        $assignment = app(PayrollService::class)->assignTemplate($this->staff()->id, $this->template()->id);
        $assignment->delete();

        $this->get(route('payroll.staff.index', ['trashed' => 1]))->assertOk()->assertViewHas('assignments', fn ($p) => $p->total() === 1);
        $this->post(route('payroll.staff.restore', $assignment->id));
        $this->assertNotSoftDeleted($assignment);

        $assignment->delete();
        $this->delete(route('payroll.staff.force', $assignment->id));
        $this->assertNull(StaffSalary::withTrashed()->find($assignment->id));
    }

    // ---------------------------------------------------------------- payslips

    public function test_a_generated_payslip_can_be_trashed_restored_and_deleted_for_good(): void
    {
        $p = $this->payslip();

        $this->delete(route('payroll.payslips.destroy', $p))->assertSessionHas('status');
        $this->assertSoftDeleted($p);
        $this->post(route('payroll.payslips.restore', $p->id));
        $this->assertNotSoftDeleted($p);

        $this->delete(route('payroll.payslips.force', $p->id))->assertSessionHas('error');
        $p->delete();
        $this->delete(route('payroll.payslips.force', $p->id))->assertSessionHas('status');
        $this->assertNull(Payslip::withTrashed()->find($p->id));
    }

    public function test_a_paid_payslip_cannot_be_deleted_but_can_be_viewed_and_annotated(): void
    {
        $p = $this->payslip();
        app(PayrollService::class)->markPaid($p, 'cash');
        $other = $this->payslip($this->staff('Karim'), '2026-02');

        $this->delete(route('payroll.payslips.destroy', $p))->assertSessionHas('error');
        $this->assertNotSoftDeleted($p);

        $this->post(route('payroll.payslips.bulk'), ['action' => 'delete', 'ids' => [$p->id, $other->id]])
            ->assertSessionHas('status')->assertSessionHas('error');
        $this->assertNotSoftDeleted($p);
        $this->assertSoftDeleted($other);

        $this->get(route('payroll.payslips.show', $p))->assertOk();
        $this->put(route('payroll.payslips.update', $p), ['note' => 'Eid bonus paid separately'])->assertSessionHasNoErrors();
        $this->assertSame('Eid bonus paid separately', $p->fresh()->note);
    }

    public function test_selected_payslips_are_paid_in_one_go_from_the_bulk_bar(): void
    {
        $a = $this->payslip();
        $b = $this->payslip($this->staff('Karim'));

        $this->post(route('payroll.payslips.bulkPay'), ['ids' => [$a->id, $b->id], 'payment_method' => 'cash'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $a->fresh()->status);
        $this->assertSame('paid', $b->fresh()->status);
        $this->assertSame(2, AccountTransaction::where('source_module', 'payroll')->count());
    }

    public function test_the_payslip_list_is_paginated_and_numbered(): void
    {
        $template = $this->template();
        foreach (range(1, 25) as $i) {
            $staff = $this->staff('Person'.$i);
            app(PayrollService::class)->assignTemplate($staff->id, $template->id);
            app(PayrollService::class)->generateFor($staff->id, '2026-01');
        }

        $this->get(route('payroll.payslips.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
    }

    // ---------------------------------------------------------------- advances

    private function advance(string $status = 'pending', float $amount = 1000, ?Staff $staff = null): SalaryAdvance
    {
        $staff ??= $this->staff();
        if (! StaffSalary::where('staff_id', $staff->id)->exists()) {
            app(PayrollService::class)->assignTemplate($staff->id, (SalaryTemplate::first() ?? $this->template())->id);
        }

        return SalaryAdvance::create([
            'staff_id' => $staff->id, 'amount' => $amount, 'status' => $status, 'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);
    }

    public function test_a_pending_advance_is_trashed_restored_and_deleted_for_good(): void
    {
        $a = $this->advance();

        $this->delete(route('payroll.advances.destroy', $a))->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->post(route('payroll.advances.restore', $a->id));
        $this->assertNotSoftDeleted($a);

        $a->delete();
        $this->delete(route('payroll.advances.force', $a->id));
        $this->assertNull(SalaryAdvance::withTrashed()->find($a->id));
    }

    public function test_deleting_an_approved_advance_takes_its_expense_out_of_the_books_and_restoring_puts_it_back(): void
    {
        $a = $this->advance();
        $this->post(route('payroll.advances.review', $a), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame(1, AccountTransaction::where('source_module', 'salary_advance')->count());

        $this->delete(route('payroll.advances.destroy', $a))->assertSessionHas('status');
        $this->assertSame(0, AccountTransaction::where('source_module', 'salary_advance')->count());

        $this->post(route('payroll.advances.restore', $a->id))->assertSessionHasNoErrors();
        $this->assertSame(1, AccountTransaction::where('source_module', 'salary_advance')->count());
        $this->assertNotSoftDeleted($a);
    }

    public function test_an_advance_that_payslips_have_started_to_recover_cannot_be_deleted(): void
    {
        $a = $this->advance('approved');
        $a->update(['recovered_amount' => 200]);

        $this->delete(route('payroll.advances.destroy', $a))->assertSessionHas('error');
        $this->assertNotSoftDeleted($a);
    }

    public function test_a_decision_is_made_once_and_a_pending_amount_stays_within_the_limit_when_edited(): void
    {
        $a = $this->advance('pending', 1000);

        $this->post(route('payroll.advances.review', $a), ['status' => 'rejected'])->assertSessionHasNoErrors();
        $this->post(route('payroll.advances.review', $a), ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame('rejected', $a->fresh()->status);

        $b = $this->advance('pending', 1000);
        $this->put(route('payroll.advances.update', $b), ['amount' => 25000, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->put(route('payroll.advances.update', $b), ['amount' => 5000, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertEquals(5000, $b->fresh()->amount);
    }

    // -------------------------------------------------------------- permissions

    public function test_a_user_without_payroll_permission_cannot_delete_restore_or_force_delete(): void
    {
        $t = $this->template();
        $this->actingAsRole('teacher');

        $this->get(route('payroll.templates.index'))->assertForbidden();
        $this->delete(route('payroll.templates.destroy', $t))->assertForbidden();
        $this->post(route('payroll.templates.restore', $t->id))->assertForbidden();
        $this->delete(route('payroll.templates.force', $t->id))->assertForbidden();
        $this->post(route('payroll.templates.bulk'), ['action' => 'delete', 'ids' => [$t->id]])->assertForbidden();
    }
}
