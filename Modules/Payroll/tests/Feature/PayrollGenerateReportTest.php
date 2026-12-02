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
 * QA M-8: the basic salary typed on the staff form is not what payroll pays, and
 * "0 payslip(s) generated" never said why. The generation now explains who was
 * skipped and why, and can (opt-in) pay untemplated staff their recorded basic.
 */
class PayrollGenerateReportTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function staff(float $basic = 20000): Staff
    {
        $n = ++$this->seq;
        $user = User::create(['name' => 'Staff '.$n, 'username' => 'staff'.$n, 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create(['user_id' => $user->id, 'first_name' => 'Staff'.$n, 'basic_salary' => $basic, 'is_active' => true]);
    }

    private function templated(float $basic = 20000): Staff
    {
        $staff = $this->staff();
        $template = SalaryTemplate::first() ?? SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => $basic, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($staff->id, $template->id);

        return $staff;
    }

    private function generate(array $extra = [])
    {
        return $this->post(route('payroll.generate.store'), ['period' => now()->format('Y-m')] + $extra);
    }

    public function test_a_run_with_nobody_set_up_says_so_instead_of_just_zero(): void
    {
        $this->generate()->assertSessionHas('error', fn ($m) => str_contains($m, '0 payslip(s)') && str_contains($m, 'Nobody is set up'));
    }

    public function test_staff_without_a_template_are_counted_and_named_in_the_message(): void
    {
        $this->templated();
        $this->staff(30000);
        $this->staff(30000);

        $this->generate()->assertSessionHas('status', fn ($m) => str_contains($m, '1 payslip(s)') && str_contains($m, '2 active staff have no salary template'));

        $this->assertSame(1, Payslip::count());
    }

    public function test_running_a_month_twice_says_the_payslips_already_exist(): void
    {
        $this->templated();
        $this->generate();

        $this->generate()->assertSessionHas('error', fn ($m) => str_contains($m, '0 payslip(s)') && str_contains($m, 'already had a payslip'));
        $this->assertSame(1, Payslip::count());
    }

    public function test_a_payslip_in_the_trash_is_reported_not_regenerated(): void
    {
        $this->templated();
        $this->generate();
        Payslip::first()->delete();

        $this->generate()->assertSessionHas('error', fn ($m) => str_contains($m, 'in the Trash'));
        $this->assertSame(0, Payslip::count());
        $this->assertSame(1, Payslip::onlyTrashed()->count());
    }

    public function test_the_staff_form_basic_is_not_used_unless_asked_for(): void
    {
        $this->staff(30000);

        $this->generate();
        $this->assertSame(0, Payslip::count());

        $this->generate(['include_untemplated' => 1])->assertSessionHas('status', fn ($m) => str_contains($m, '1 payslip(s)') && str_contains($m, 'basic salary on the staff record'));

        $slip = Payslip::first();
        $this->assertNull($slip->salary_template_id);
        $this->assertEquals(30000, $slip->net_pay);
        $this->assertSame(1, $slip->items()->count());
    }

    public function test_staff_with_no_recorded_basic_are_still_skipped_when_asked_for(): void
    {
        $this->staff(0);

        $this->generate(['include_untemplated' => 1])->assertSessionHas('error');
        $this->assertSame(0, Payslip::count());
    }

    public function test_a_template_that_nets_below_zero_pays_nobody_and_is_reported(): void
    {
        $staff = $this->templated();
        $template = SalaryTemplate::first();
        // Set up before negative nets were refused: a deduction bigger than the pay.
        $template->components()->create(['name' => 'Loan', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 50000, 'position' => 1]);

        $this->generate()->assertSessionHas('error', fn ($m) => str_contains($m, 'deductions are more than its earnings'));
        $this->assertSame(0, Payslip::count());
        $this->assertNotNull($staff);
    }

    public function test_the_generate_page_shows_the_counts(): void
    {
        $this->templated();
        $this->staff();

        $this->get(route('payroll.generate.create'))->assertOk()->assertSee('Staff without a salary template');
    }

    public function test_a_distant_or_future_month_is_refused(): void
    {
        $this->post(route('payroll.generate.store'), ['period' => '1999-12'])->assertSessionHasErrors('period');
        $this->post(route('payroll.generate.store'), ['period' => now()->addMonth()->format('Y-m')])->assertSessionHasErrors('period');
    }
}
