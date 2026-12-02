<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffSalary;
use Modules\Payroll\Services\PayrollService;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Deleting (trashing, restoring, deleting for good) payroll rows has its own permission,
 * `payroll.delete`. It used to ride on `payroll.edit`, so whoever could fix a payslip
 * could also wipe it, and a school could not hand out "edit without delete".
 */
class PayrollDeletePermissionTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function actingWith(array $permissions): User
    {
        $user = User::create(['name' => 'Clerk '.(++$this->seq), 'username' => 'clerk'.$this->seq, 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }

    private function staff(string $name = 'Rahim'): Staff
    {
        $user = User::create(['name' => $name, 'username' => strtolower($name).(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create(['user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'basic_salary' => 20000, 'is_active' => true]);
    }

    /** @return array{template: SalaryTemplate, assignment: StaffSalary, payslip: Payslip, advance: SalaryAdvance} */
    private function rows(): array
    {
        $template = SalaryTemplate::create(['name' => 'Scale '.(++$this->seq), 'basic_salary' => 20000, 'is_active' => true]);
        $staff = $this->staff();
        $service = app(PayrollService::class);
        $service->assignTemplate($staff->id, $template->id);
        $payslip = $service->generateFor($staff->id, '2026-01');
        $advance = SalaryAdvance::create([
            'staff_id' => $staff->id, 'amount' => 1000, 'status' => 'pending', 'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        return [
            'template' => SalaryTemplate::create(['name' => 'Spare '.(++$this->seq), 'basic_salary' => 10000, 'is_active' => true]),
            'assignment' => StaffSalary::where('staff_id', $staff->id)->firstOrFail(),
            'payslip' => $payslip,
            'advance' => $advance,
        ];
    }

    public function test_a_user_with_payroll_delete_can_delete_and_restore_in_every_payroll_list(): void
    {
        $r = $this->rows();
        $this->actingWith(['payroll.view', 'payroll.delete']);   // no payroll.edit

        // Deleting does not give the right to edit (checked first: a trashed row no longer resolves).
        $this->get(route('payroll.templates.edit', $r['template']))->assertForbidden();
        $this->get(route('payroll.staff.edit', $r['assignment']))->assertForbidden();

        $this->delete(route('payroll.templates.destroy', $r['template']))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($r['template']);
        $this->post(route('payroll.templates.restore', $r['template']->id));
        $this->assertNotSoftDeleted($r['template']);

        $this->delete(route('payroll.staff.destroy', $r['assignment']))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($r['assignment']);

        $this->delete(route('payroll.payslips.destroy', $r['payslip']))->assertSessionHas('status');
        $this->assertSoftDeleted($r['payslip']);
        $this->post(route('payroll.payslips.restore', $r['payslip']->id));
        $this->assertNotSoftDeleted($r['payslip']);
        $this->post(route('payroll.payslips.bulk'), ['action' => 'delete', 'ids' => [$r['payslip']->id]])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($r['payslip']);
        $this->delete(route('payroll.payslips.force', $r['payslip']->id))->assertSessionHas('status');
        $this->assertNull(Payslip::withTrashed()->find($r['payslip']->id));

        $this->delete(route('payroll.advances.destroy', $r['advance']))->assertSessionHas('status');
        $this->assertSoftDeleted($r['advance']);
        $this->delete(route('payroll.advances.force', $r['advance']->id))->assertSessionHas('status');
        $this->assertNull(SalaryAdvance::withTrashed()->find($r['advance']->id));

    }

    public function test_payroll_edit_alone_no_longer_deletes_anything(): void
    {
        $r = $this->rows();
        $this->actingWith(['payroll.view', 'payroll.edit']);   // can fix a payslip, cannot wipe one

        $this->get(route('payroll.templates.edit', $r['template']))->assertOk();
        $this->get(route('payroll.payslips.edit', $r['payslip']))->assertOk();

        $this->delete(route('payroll.templates.destroy', $r['template']))->assertForbidden();
        $this->post(route('payroll.templates.restore', $r['template']->id))->assertForbidden();
        $this->delete(route('payroll.templates.force', $r['template']->id))->assertForbidden();
        $this->post(route('payroll.templates.bulk'), ['action' => 'delete', 'ids' => [$r['template']->id]])->assertForbidden();

        $this->delete(route('payroll.staff.destroy', $r['assignment']))->assertForbidden();
        $this->post(route('payroll.staff.bulk'), ['action' => 'delete', 'ids' => [$r['assignment']->id]])->assertForbidden();

        $this->delete(route('payroll.payslips.destroy', $r['payslip']))->assertForbidden();
        $this->post(route('payroll.payslips.restore', $r['payslip']->id))->assertForbidden();
        $this->delete(route('payroll.payslips.force', $r['payslip']->id))->assertForbidden();
        $this->post(route('payroll.payslips.bulk'), ['action' => 'delete', 'ids' => [$r['payslip']->id]])->assertForbidden();

        $this->delete(route('payroll.advances.destroy', $r['advance']))->assertForbidden();
        $this->post(route('payroll.advances.restore', $r['advance']->id))->assertForbidden();
        $this->delete(route('payroll.advances.force', $r['advance']->id))->assertForbidden();
        $this->post(route('payroll.advances.bulk'), ['action' => 'delete', 'ids' => [$r['advance']->id]])->assertForbidden();

        $this->assertNotSoftDeleted($r['template']);
        $this->assertNotSoftDeleted($r['assignment']);
        $this->assertNotSoftDeleted($r['payslip']);
        $this->assertNotSoftDeleted($r['advance']);

        // What edit is for still works: an advance can be reviewed.
        $this->post(route('payroll.advances.review', $r['advance']), ['status' => 'rejected'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $r['advance']->fresh()->status);
    }

    public function test_the_buttons_follow_the_permissions(): void
    {
        $r = $this->rows();
        $deleteForm = fn (string $route, $model) => 'action="'.route($route, $model).'"';

        $this->actingWith(['payroll.view', 'payroll.edit']);
        $this->get(route('payroll.templates.index'))->assertOk()
            ->assertSee(route('payroll.templates.edit', $r['template']), false)
            ->assertDontSee($deleteForm('payroll.templates.destroy', $r['template']), false)
            ->assertDontSee('action="'.route('payroll.templates.bulk').'"', false);
        $this->get(route('payroll.payslips.index'))->assertOk()
            ->assertSee(route('payroll.payslips.edit', $r['payslip']), false)
            ->assertDontSee($deleteForm('payroll.payslips.destroy', $r['payslip']), false)
            ->assertSee(route('payroll.payslips.bulkPay'), false)       // the bulk bar is still there for "pay selected" ...
            ->assertDontSee(__('kit.delete_selected'));                 // ... without a delete button in it

        $this->actingWith(['payroll.view', 'payroll.delete']);
        $this->get(route('payroll.templates.index'))->assertOk()
            ->assertDontSee(route('payroll.templates.edit', $r['template']), false)
            ->assertSee($deleteForm('payroll.templates.destroy', $r['template']), false)
            ->assertSee('action="'.route('payroll.templates.bulk').'"', false);
        $this->get(route('payroll.payslips.index'))->assertOk()
            ->assertSee($deleteForm('payroll.payslips.destroy', $r['payslip']), false)
            ->assertSee(__('kit.delete_selected'))
            ->assertDontSee(route('payroll.payslips.bulkPay'), false);  // paying needs payroll.edit
    }

    public function test_a_user_with_neither_is_refused(): void
    {
        $r = $this->rows();
        $this->actingAsRole('teacher');

        $this->delete(route('payroll.payslips.destroy', $r['payslip']))->assertForbidden();
        $this->delete(route('payroll.advances.destroy', $r['advance']))->assertForbidden();
        $this->delete(route('payroll.staff.destroy', $r['assignment']))->assertForbidden();
        $this->assertFalse(User::where('username', 'teacher-tester')->first()->can('payroll.delete'));
    }
}
