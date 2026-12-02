<?php

namespace Modules\StaffPortal\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Foundation\Models\Setting;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Payroll\Models\SalaryAdvance;
use Tests\TestCase;

/**
 * QA L-3: the staff portal wore a purple theme, the product name and had no tab bar. It now
 * uses the parent portal's design (green, school name from Settings, bottom tabs on phones,
 * 44px targets) — and its lists are paginated and numbered.
 */
class StaffPortalPagesTest extends TestCase
{
    use RefreshDatabase;

    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $this->staff = app(StaffService::class)->create(['first_name' => 'Rina', 'role' => 'teacher', 'mobile' => '01711000666', 'is_active' => true]);
        $this->actingAs($this->staff->user);
    }

    public function test_every_portal_page_renders_with_the_school_identity_and_a_tab_bar(): void
    {
        Setting::create(['group' => 'general', 'key' => 'school_name', 'value' => 'Green Valley School', 'type' => 'string']);
        StaffAttendance::create(['staff_id' => $this->staff->id, 'date' => now()->toDateString(), 'status' => 'P']);

        foreach (['dashboard', 'payslips.index', 'attendance.index', 'advances.index', 'advances.create', 'resignation.index', 'resignation.create'] as $name) {
            $page = $this->get(route('staffportal.'.$name))->assertOk();

            $page->assertSee('Green Valley School')            // the school, not the product
                ->assertSee('class="tabbar"', false)            // bottom tab bar for phones
                ->assertSee('#0d7d5e', false)                   // green theme colour
                ->assertDontSee('#4f46e5', false);              // the old purple
        }
    }

    public function test_the_attendance_page_survives_a_bad_date_and_counts_the_whole_range(): void
    {
        foreach (range(0, 24) as $i) {
            StaffAttendance::create(['staff_id' => $this->staff->id, 'date' => now()->subDays($i)->toDateString(), 'status' => $i % 5 === 0 ? 'A' : 'P']);
        }

        $this->get(route('staffportal.attendance.index', ['from' => 'garbage']))->assertSessionHasErrors('from');
        $this->get(route('staffportal.attendance.index', ['from' => now()->subDays(40)->toDateString()]))->assertOk()
            ->assertViewHas('records', fn ($p) => $p->total() === 25 && $p->count() === 20)   // paginated, 20 a page
            ->assertViewHas('summary', fn ($s) => $s->firstWhere('label', 'Absent')['count'] === 5);
    }

    public function test_lists_are_paginated_and_numbered(): void
    {
        foreach (range(1, 12) as $i) {
            SalaryAdvance::create(['staff_id' => $this->staff->id, 'amount' => 100 + $i, 'status' => 'pending', 'requested_at' => now()]);
        }

        $this->get(route('staffportal.advances.index'))->assertOk()
            ->assertViewHas('advances', fn ($p) => $p->total() === 12 && $p->count() === 10);
        $this->get(route('staffportal.advances.index', ['page' => 2]))->assertOk()->assertSee('11')->assertSee('12');
    }

    public function test_resignation_dates_are_sane_and_a_second_request_is_refused(): void
    {
        $this->post(route('staffportal.resignation.store'), ['intended_last_day' => '2090-01-01'])->assertSessionHasErrors('intended_last_day');
        $this->post(route('staffportal.resignation.store'), ['intended_last_day' => now()->subDay()->toDateString()])->assertSessionHasErrors('intended_last_day');

        $this->post(route('staffportal.resignation.store'), ['intended_last_day' => now()->addDays(20)->toDateString(), 'reason' => 'Moving'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ResignationApplication::where('staff_id', $this->staff->id)->count());

        // A second one while the first waits is refused (the form page redirects, and a forced POST errors).
        $this->get(route('staffportal.resignation.create'))->assertRedirect(route('staffportal.resignation.index'));
        $this->post(route('staffportal.resignation.store'), ['intended_last_day' => now()->addDays(30)->toDateString()])
            ->assertSessionHasErrors('intended_last_day');
        $this->assertSame(1, ResignationApplication::where('staff_id', $this->staff->id)->count());
    }

    public function test_a_user_without_a_staff_profile_gets_a_403(): void
    {
        $this->actingAsRole('super-admin');   // has no Staff row

        $this->get(route('staffportal.dashboard'))->assertForbidden();
    }
}
