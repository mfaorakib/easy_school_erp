<?php

namespace Modules\HumanResource\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/**
 * Staff form. A staff member's mobile doubles as their login username, so
 * free text ("abc") produced a nonsense login; a joining date before the
 * birth date saved; and a huge salary died with a 500.
 */
class StaffValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @param array<string,mixed> $over */
    private function payload(array $over = []): array
    {
        return $over + [
            'first_name' => 'Rahim', 'role' => 'teacher',
            'mobile' => '01711000777', 'email' => 'rahim@example.test',
            'date_of_birth' => '1990-05-05', 'date_of_joining' => '2020-01-01',
            'basic_salary' => 25000,
        ];
    }

    public function test_a_valid_staff_member_saves(): void
    {
        $this->post('/hr/staff', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, Staff::count());
    }

    public function test_a_non_numeric_mobile_is_rejected(): void
    {
        $this->post('/hr/staff', $this->payload(['mobile' => 'abc']))->assertSessionHasErrors('mobile');

        $this->assertSame(0, Staff::count());
    }

    public function test_international_and_plain_numbers_are_accepted(): void
    {
        $this->post('/hr/staff', $this->payload(['mobile' => '+8801711000777']))->assertSessionHasNoErrors();
        $this->post('/hr/staff', $this->payload(['mobile' => '01811000888', 'email' => 'b@example.test']))
            ->assertSessionHasNoErrors();
    }

    public function test_joining_before_birth_is_rejected(): void
    {
        $this->post('/hr/staff', $this->payload(['date_of_birth' => '2000-01-01', 'date_of_joining' => '1990-01-01']))
            ->assertSessionHasErrors('date_of_joining');
    }

    public function test_leaving_before_joining_is_rejected(): void
    {
        $this->post('/hr/staff', $this->payload(['leaving_date' => '2019-01-01']))->assertSessionHasErrors('leaving_date');
    }

    public function test_joining_may_be_left_blank_without_tripping_the_date_checks(): void
    {
        $this->post('/hr/staff', $this->payload(['date_of_birth' => null, 'date_of_joining' => null]))
            ->assertSessionHasNoErrors();
    }

    public function test_an_absurd_salary_is_a_validation_error_not_a_500(): void
    {
        $this->post('/hr/staff', $this->payload(['basic_salary' => '99999999999999']))
            ->assertSessionHasErrors('basic_salary');
    }
}
