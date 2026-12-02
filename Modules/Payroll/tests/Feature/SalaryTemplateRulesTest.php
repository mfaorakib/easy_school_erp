<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payroll\Models\SalaryComponent;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/**
 * QA P-1 (a 5,00,000 deduction on a template gave a net pay of −4,75,100) and
 * P-2 (duplicate template names, a 0 basic salary and 3 decimals were all accepted).
 */
class SalaryTemplateRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function template(string $name = 'Teacher', float $basic = 20000): SalaryTemplate
    {
        return SalaryTemplate::create(['name' => $name, 'basic_salary' => $basic, 'is_active' => true]);
    }

    private function mkComponent(SalaryTemplate $t, string $type, string $calc, float $value, string $name = 'Line'): SalaryComponent
    {
        return $t->components()->create(['name' => $name, 'type' => $type, 'calc_type' => $calc, 'value' => $value, 'position' => 1]);
    }

    // -------------------------------------------------------------------- P-1

    public function test_a_deduction_larger_than_the_pay_is_refused(): void
    {
        $t = $this->template();

        $this->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'Fine', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 500000,
        ])->assertSessionHasErrors('value');

        $this->assertSame(0, $t->components()->count());
    }

    public function test_a_deduction_equal_to_the_pay_is_the_limit(): void
    {
        $t = $this->template();

        $this->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'Loan', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 20000,
        ])->assertSessionHasNoErrors();
        $this->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'More', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 0.01,
        ])->assertSessionHasErrors('value');

        $this->assertSame(0.0, app(PayrollService::class)->templateTotals($t->fresh()->load('components'))['net']);
    }

    public function test_earnings_count_towards_what_deductions_can_take(): void
    {
        $t = $this->template();
        $this->mkComponent($t, 'earning', 'fixed', 5000, 'Medical');

        $this->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'Tax', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 24000,
        ])->assertSessionHasNoErrors();
    }

    public function test_lowering_the_basic_cannot_push_the_net_pay_below_zero(): void
    {
        $t = $this->template('Teacher', 20000);
        $this->mkComponent($t, 'deduction', 'fixed', 15000, 'Loan');

        $this->put(route('payroll.templates.update', $t), ['name' => 'Teacher', 'basic_salary' => 10000])->assertSessionHasErrors('basic_salary');
        $this->assertEquals(20000, $t->fresh()->basic_salary);

        $this->put(route('payroll.templates.update', $t), ['name' => 'Teacher', 'basic_salary' => 16000])->assertSessionHasNoErrors();
    }

    public function test_removing_an_earning_cannot_leave_the_deductions_bigger_than_the_pay(): void
    {
        $t = $this->template('Teacher', 10000);
        $bonus = $this->mkComponent($t, 'earning', 'fixed', 8000, 'Bonus');
        $this->mkComponent($t, 'deduction', 'fixed', 15000, 'Loan');

        $this->delete(route('payroll.templates.components.remove', $bonus))->assertSessionHasErrors('value');
        $this->assertNotSoftDeleted($bonus);
    }

    // -------------------------------------------------------------------- P-2

    public function test_two_templates_cannot_share_a_name(): void
    {
        $this->template('Teacher');

        $this->post(route('payroll.templates.store'), ['name' => 'Teacher', 'basic_salary' => 15000])->assertSessionHasErrors('name');
        $this->post(route('payroll.templates.store'), ['name' => 'Clerk', 'basic_salary' => 15000])->assertSessionHasNoErrors();
        $this->assertSame(2, SalaryTemplate::count());
    }

    public function test_a_name_held_by_a_trashed_template_is_also_refused_and_says_so(): void
    {
        $this->template('Teacher')->delete();

        $this->post(route('payroll.templates.store'), ['name' => 'Teacher', 'basic_salary' => 15000])
            ->assertSessionHasErrors(['name' => __('a3.template_name_taken')]);
    }

    public function test_a_template_can_be_saved_again_under_its_own_name(): void
    {
        $t = $this->template('Teacher');

        $this->put(route('payroll.templates.update', $t), ['name' => 'Teacher', 'basic_salary' => 21000])->assertSessionHasNoErrors();
    }

    public function test_a_zero_basic_salary_is_refused(): void
    {
        $this->post(route('payroll.templates.store'), ['name' => 'Free', 'basic_salary' => 0])->assertSessionHasErrors('basic_salary');
        $this->post(route('payroll.templates.store'), ['name' => 'Penny', 'basic_salary' => 0.01])->assertSessionHasNoErrors();
    }

    public function test_more_than_two_decimals_are_refused_on_the_basic_and_on_components(): void
    {
        $this->post(route('payroll.templates.store'), ['name' => 'Odd', 'basic_salary' => 1000.999])->assertSessionHasErrors('basic_salary');

        $t = $this->template();
        $this->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'Odd', 'type' => 'earning', 'calc_type' => 'fixed', 'value' => 10.555,
        ])->assertSessionHasErrors('value');
    }

    public function test_a_rejected_component_does_not_refill_the_template_name_field(): void
    {
        $t = $this->template('Teacher');

        $this->from(route('payroll.templates.edit', $t))->post(route('payroll.templates.components.add', $t), [
            'component_name' => 'Fine', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 500000,
        ]);

        $this->followingRedirects()->get(route('payroll.templates.edit', $t))->assertSee('value="Teacher"', false);
    }
}
