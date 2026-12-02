<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Tests\TestCase;

/**
 * Salary advances.
 *
 * Found in the browser: a teacher on 25,000 asked for 99,999,999,999 through
 * the staff portal and it was approved. Recovery then took the entire net pay
 * of every later payslip (payable 0.00), indefinitely.
 */
class SalaryAdvanceLimitTest extends TestCase
{
    use RefreshDatabase;

    private Staff $staff;

    private User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $this->staffUser = User::create([
            'name' => 'Teacher One', 'username' => 'teacher-one', 'password' => bcrypt('password'), 'is_active' => true,
        ]);
        $this->staffUser->assignRole('teacher');

        $this->staff = Staff::create([
            'user_id' => $this->staffUser->id, 'first_name' => 'Teacher', 'last_name' => 'One',
            'basic_salary' => 25000, 'is_active' => true,
        ]);

        $template = SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => 20000, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($this->staff->id, $template->id);
    }

    private function request(float|int $amount)
    {
        $this->actingAs($this->staffUser);

        return $this->post('/staff-portal/advances', ['amount' => $amount, 'reason' => 'QA']);
    }

    public function test_an_advance_within_one_months_pay_is_accepted(): void
    {
        $this->request(5000)->assertSessionHasNoErrors();

        $this->assertSame(1, SalaryAdvance::count());
    }

    public function test_an_advance_above_one_months_net_pay_is_refused(): void
    {
        $this->request(20001)->assertSessionHasErrors('amount');

        $this->assertSame(0, SalaryAdvance::count());
    }

    public function test_an_absurd_amount_is_refused_before_it_reaches_the_database(): void
    {
        $this->request(99999999999)->assertSessionHasErrors('amount');

        $this->assertSame(0, SalaryAdvance::count());
    }

    public function test_the_limit_counts_what_is_already_owed(): void
    {
        SalaryAdvance::create([
            'staff_id' => $this->staff->id, 'amount' => 15000, 'status' => SalaryAdvance::STATUS_APPROVED,
            'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        $this->request(6000)->assertSessionHasErrors('amount');
        $this->request(5000)->assertSessionHasNoErrors();
    }

    /** QA P-3: three pending requests that were each under the limit added up to more than it. */
    public function test_requests_still_waiting_for_an_answer_count_towards_the_limit(): void
    {
        $this->request(8000)->assertSessionHasNoErrors();
        $this->request(8000)->assertSessionHasNoErrors();
        $this->request(8000)->assertSessionHasErrors('amount');
        $this->request(4000)->assertSessionHasNoErrors();

        $this->assertSame(3, SalaryAdvance::count());
        $this->assertEquals(20000, SalaryAdvance::sum('amount'));
    }

    public function test_a_rejected_request_no_longer_counts(): void
    {
        $this->request(15000)->assertSessionHasNoErrors();
        SalaryAdvance::first()->update(['status' => SalaryAdvance::STATUS_REJECTED]);

        $this->request(15000)->assertSessionHasNoErrors();
    }

    public function test_pending_requests_do_not_block_approving_one_of_them(): void
    {
        $first = SalaryAdvance::create([
            'staff_id' => $this->staff->id, 'amount' => 12000, 'status' => SalaryAdvance::STATUS_PENDING,
            'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);
        SalaryAdvance::create([
            'staff_id' => $this->staff->id, 'amount' => 8000, 'status' => SalaryAdvance::STATUS_PENDING,
            'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        $this->actingAsRole('super-admin');
        $this->post("/payroll/advances/{$first->id}/review", ['status' => 'approved'])->assertSessionHasNoErrors();

        $this->assertSame(SalaryAdvance::STATUS_APPROVED, $first->fresh()->status);
    }

    public function test_an_oversized_request_cannot_be_approved_either(): void
    {
        $advance = SalaryAdvance::create([
            'staff_id' => $this->staff->id, 'amount' => 90000, 'status' => SalaryAdvance::STATUS_PENDING,
            'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        $this->actingAsRole('super-admin');
        $this->post("/payroll/advances/{$advance->id}/review", ['status' => 'approved'])->assertSessionHasErrors('amount');

        $this->assertSame(SalaryAdvance::STATUS_PENDING, $advance->fresh()->status);
    }

    public function test_an_oversized_request_can_still_be_rejected(): void
    {
        $advance = SalaryAdvance::create([
            'staff_id' => $this->staff->id, 'amount' => 90000, 'status' => SalaryAdvance::STATUS_PENDING,
            'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);

        $this->actingAsRole('super-admin');
        $this->post("/payroll/advances/{$advance->id}/review", ['status' => 'rejected'])->assertSessionHasNoErrors();

        $this->assertSame(SalaryAdvance::STATUS_REJECTED, $advance->fresh()->status);
    }
}
