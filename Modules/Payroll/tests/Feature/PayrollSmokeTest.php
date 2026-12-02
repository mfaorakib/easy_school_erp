<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/** Every index / create / show / edit page of the module renders for a super-admin (Blade errors are otherwise invisible). */
class PayrollSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $user = User::create(['name' => 'Smoke Staff', 'username' => 'smoke-staff', 'password' => bcrypt('x'), 'is_active' => true]);
        $staff = Staff::create(['user_id' => $user->id, 'first_name' => 'Smoke', 'basic_salary' => 20000, 'is_active' => true]);
        $loose = User::create(['name' => 'No Template', 'username' => 'no-template', 'password' => bcrypt('x'), 'is_active' => true]);
        Staff::create(['user_id' => $loose->id, 'first_name' => 'Loose', 'basic_salary' => 15000, 'is_active' => true]);

        $template = SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => 20000, 'is_active' => true]);
        $template->components()->create(['name' => 'Medical', 'type' => 'earning', 'calc_type' => 'fixed', 'value' => 1000, 'position' => 1]);
        $template->components()->create(['name' => 'Tax', 'type' => 'deduction', 'calc_type' => 'percent', 'value' => 5, 'position' => 2]);
        $assignment = app(PayrollService::class)->assignTemplate($staff->id, $template->id);
        $payslip = app(PayrollService::class)->generateFor($staff->id, now()->format('Y-m'));
        $advance = SalaryAdvance::create(['staff_id' => $staff->id, 'amount' => 500, 'status' => 'pending', 'recovered_amount' => 0, 'requested_at' => now()->toDateString()]);
        $approved = SalaryAdvance::create(['staff_id' => $staff->id, 'amount' => 500, 'status' => 'approved', 'recovered_amount' => 100, 'requested_at' => now()->toDateString(), 'reviewed_at' => now()]);

        $pages = [
            route('payroll.templates.index'), route('payroll.templates.index', ['trashed' => 1]), route('payroll.templates.create'),
            route('payroll.templates.show', $template), route('payroll.templates.edit', $template),
            route('payroll.staff.index'), route('payroll.staff.index', ['trashed' => 1]), route('payroll.staff.create'),
            route('payroll.staff.create', ['staff_id' => $staff->id]), route('payroll.staff.show', $assignment), route('payroll.staff.edit', $assignment),
            route('payroll.generate.create'),
            route('payroll.payslips.index'), route('payroll.payslips.index', ['trashed' => 1]), route('payroll.payslips.index', ['period' => now()->format('Y-m'), 'status' => 'generated']),
            route('payroll.payslips.show', $payslip), route('payroll.payslips.edit', $payslip), route('payroll.payslips.bankAdvice'),
            route('payroll.advances.index'), route('payroll.advances.index', ['trashed' => 1]), route('payroll.advances.show', $advance), route('payroll.advances.show', $approved),
            route('payroll.advances.edit', $advance), route('payroll.advances.edit', $approved),
            route('payroll.summary'), route('payroll.summary', ['period' => now()->format('Y-m')]),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        // And the show page of a paid payslip (no pay form).
        app(PayrollService::class)->markPaid($payslip, 'cash');
        $this->get(route('payroll.payslips.show', $payslip))->assertOk();
    }
}
