<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payroll\Models\SalaryTemplate;
use Tests\TestCase;

/**
 * Salary template form and its components.
 *
 * Found by typing into the real form: a basic salary of 99999999999 reached the
 * decimal(12,2) column and died with a 500, and a percentage component could be
 * set to more than 100% of the basic.
 */
class SalaryTemplateValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function template(): SalaryTemplate
    {
        return SalaryTemplate::create(['name' => 'Teacher', 'basic_salary' => 20000, 'is_active' => true]);
    }

    public function test_a_valid_template_saves(): void
    {
        $this->post('/payroll/templates', ['name' => 'Teacher', 'basic_salary' => 25000])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, SalaryTemplate::count());
    }

    public function test_the_largest_amount_the_column_holds_is_still_accepted(): void
    {
        $this->post('/payroll/templates', ['name' => 'Top', 'basic_salary' => 9999999.99])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, SalaryTemplate::count());
    }

    public function test_a_salary_too_large_for_the_column_is_a_field_error_not_a_500(): void
    {
        $this->post('/payroll/templates', ['name' => 'Typo', 'basic_salary' => 99999999999])
            ->assertSessionHasErrors('basic_salary');

        $this->assertSame(0, SalaryTemplate::count());
    }

    public function test_a_negative_salary_is_rejected(): void
    {
        $this->post('/payroll/templates', ['name' => 'Neg', 'basic_salary' => -1])
            ->assertSessionHasErrors('basic_salary');
    }

    public function test_updating_a_template_with_a_huge_salary_is_rejected_and_changes_nothing(): void
    {
        $template = $this->template();

        $this->put("/payroll/templates/{$template->id}", ['name' => 'Teacher', 'basic_salary' => 99999999999])
            ->assertSessionHasErrors('basic_salary');

        $this->assertEquals(20000, $template->fresh()->basic_salary);
    }

    public function test_a_fixed_component_too_large_for_the_column_is_rejected(): void
    {
        $template = $this->template();

        $this->post("/payroll/templates/{$template->id}/components", [
            'component_name' => 'Bonus', 'type' => 'earning', 'calc_type' => 'fixed', 'value' => 99999999999,
        ])->assertSessionHasErrors('value');

        $this->assertSame(0, $template->components()->count());
    }

    public function test_a_percentage_component_cannot_exceed_100(): void
    {
        $template = $this->template();

        $this->post("/payroll/templates/{$template->id}/components", [
            'component_name' => 'House rent', 'type' => 'earning', 'calc_type' => 'percent', 'value' => 150,
        ])->assertSessionHasErrors('value');

        $this->assertSame(0, $template->components()->count());
    }

    public function test_sensible_components_save(): void
    {
        $template = $this->template();

        $this->post("/payroll/templates/{$template->id}/components", [
            'component_name' => 'House rent', 'type' => 'earning', 'calc_type' => 'percent', 'value' => 40,
        ])->assertSessionHasNoErrors();
        $this->post("/payroll/templates/{$template->id}/components", [
            'component_name' => 'Medical', 'type' => 'earning', 'calc_type' => 'fixed', 'value' => 5000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $template->components()->count());
    }
}
