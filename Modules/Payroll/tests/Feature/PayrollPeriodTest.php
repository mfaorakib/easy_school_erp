<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/**
 * Generating payroll.
 *
 * Found in the browser: asking for 2030-01 produced 13 payslips, which the
 * staff portal then listed as the staff member's latest payslip.
 */
class PayrollPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $user = User::create(['name' => 'Paid Staff', 'username' => 'paid-staff', 'password' => bcrypt('password'), 'is_active' => true]);
        $staff = Staff::create(['user_id' => $user->id, 'first_name' => 'Paid', 'basic_salary' => 20000, 'is_active' => true]);
        $template = SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => 20000, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($staff->id, $template->id);
    }

    public function test_the_current_month_can_be_generated(): void
    {
        $this->post('/payroll/generate', ['period' => now()->format('Y-m')])->assertSessionHasNoErrors();

        $this->assertSame(1, Payslip::count());
    }

    public function test_an_earlier_month_can_be_generated(): void
    {
        $this->post('/payroll/generate', ['period' => now()->subMonth()->format('Y-m')])->assertSessionHasNoErrors();

        $this->assertSame(1, Payslip::count());
    }

    public function test_next_month_is_refused(): void
    {
        $this->post('/payroll/generate', ['period' => now()->addMonth()->format('Y-m')])->assertSessionHasErrors('period');

        $this->assertSame(0, Payslip::count());
    }

    public function test_a_far_future_month_is_refused(): void
    {
        $this->post('/payroll/generate', ['period' => '2099-01'])->assertSessionHasErrors('period');

        $this->assertSame(0, Payslip::count());
    }

    public function test_a_month_that_does_not_exist_is_refused(): void
    {
        $this->post('/payroll/generate', ['period' => '2020-13'])->assertSessionHasErrors('period');
    }
}
