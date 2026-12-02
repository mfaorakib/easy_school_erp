<?php

namespace Modules\Dashboard\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Dashboard\Services\DashboardService;
use Modules\FrontOffice\Models\AdmissionEnquiry;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * QA M-13: the dashboard shows counts, charts and feeds for the whole school to anyone holding
 * `dashboard.view`. A receptionist without `students.view` saw the student / teacher / staff /
 * guardian counts; a driver saw the bank balance. Every section now follows the permission of the
 * page it summarises, in the data as well as in the markup.
 *
 * (The sidebar and menu carry words like "Students" too, so these assert on the data-kpi /
 * data-widget hooks of the dashboard's own tiles instead of on loose text.)
 */
class DashboardPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    /** A signed-in user whose role holds `dashboard.view` plus exactly these permissions. */
    private function as(array $permissions): User
    {
        $this->n++;
        $role = Role::create(['name' => 'tester-'.$this->n, 'guard_name' => 'web']);
        $role->givePermissionTo(array_merge(['dashboard.view'], $permissions));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $u = User::create(['name' => 'Dash Tester', 'username' => 'dashtester'.$this->n, 'password' => 'Secret#123', 'is_active' => true]);
        $u->assignRole($role);
        $this->actingAs($u);

        return $u;
    }

    private function dashboard()
    {
        return $this->get('/dashboard')->assertOk();
    }

    private function tiles(string $html): array
    {
        preg_match_all('/data-kpi="([a-z]+)"/', $html, $m);

        return $m[1];
    }

    private function widgets(string $html): array
    {
        preg_match_all('/data-widget="([a-z-]+)"/', $html, $m);

        return $m[1];
    }

    public function test_someone_with_only_dashboard_view_sees_no_counts_charts_or_school_figures(): void
    {
        $this->as([]);

        $res = $this->dashboard()
            ->assertViewHas('see', fn ($see) => collect($see)->every(fn ($v) => $v === false))
            ->assertViewHas('finance', fn ($v) => $v === null)
            ->assertViewHas('attendance', fn ($v) => $v === null)
            ->assertViewHas('feeDueStatus', fn ($v) => $v === null)
            ->assertViewHas('studentsByClass', fn ($v) => $v === null)
            ->assertDontSee('class="kpi-row"', false)
            ->assertDontSee(__('ui.bank_balance'))
            ->assertDontSee(__('ui.onboarding_title'));

        $this->assertSame([], $this->tiles($res->getContent()));
        $this->assertSame([], $this->widgets($res->getContent()));
    }

    public function test_each_count_follows_its_own_permission(): void
    {
        $this->as(['students.view']);
        $this->assertEqualsCanonicalizing(['students', 'guardians'], $this->tiles($this->dashboard()->getContent()));

        $this->as(['hr.view', 'academic.view']);
        $this->assertEqualsCanonicalizing(['teachers', 'staff', 'classes'], $this->tiles($this->dashboard()->getContent()));
    }

    public function test_the_charts_follow_the_permission_of_the_page_they_summarise(): void
    {
        $this->as(['accounting.view']);
        $this->assertSame(['finance'], $this->widgets($this->dashboard()->getContent()));

        $this->as(['fees.view', 'attendance.student.view']);
        $this->assertEqualsCanonicalizing(['attendance', 'attendance-trend', 'fee-trend', 'fee-due'], $this->widgets($this->dashboard()->getContent()));

        $this->as(['students.view', 'examination.results.view', 'attendance.staff.view']);
        $this->assertEqualsCanonicalizing(['students-by-class', 'exam-results', 'staff-attendance'], $this->widgets($this->dashboard()->getContent()));
    }

    public function test_the_chart_data_endpoint_is_as_private_as_the_chart(): void
    {
        $this->as(['students.view']);
        $this->getJson(route('dashboard.widget', ['widget' => 'finance']))->assertForbidden();
        $this->getJson(route('dashboard.widget', ['widget' => 'fee-trend']))->assertForbidden();
        $this->getJson(route('dashboard.widget', ['widget' => 'attendance-trend']))->assertForbidden();

        $this->as(['accounting.view', 'fees.view', 'attendance.student.view']);
        $this->getJson(route('dashboard.widget', ['widget' => 'finance']))->assertOk();
        $this->getJson(route('dashboard.widget', ['widget' => 'fee-trend']))->assertOk();
        $this->getJson(route('dashboard.widget', ['widget' => 'attendance-trend']))->assertOk();
    }

    public function test_a_driver_and_a_librarian_get_no_school_wide_figures_and_the_super_admin_gets_all(): void
    {
        foreach (['driver', 'librarian'] as $role) {
            $this->actingAsRole($role);
            $html = $this->dashboard()->assertDontSee(__('ui.bank_balance'))->getContent();
            $this->assertSame([], $this->tiles($html), $role);
            $this->assertSame([], $this->widgets($html), $role);
        }

        $this->actingAsRole('super-admin');
        $html = $this->dashboard()->getContent();
        $this->assertEqualsCanonicalizing(['students', 'teachers', 'staff', 'guardians', 'classes'], $this->tiles($html));
        $this->assertEqualsCanonicalizing(
            ['finance', 'attendance', 'students-by-class', 'attendance-trend', 'fee-trend', 'staff-attendance', 'exam-results', 'fee-due'],
            $this->widgets($html)
        );
    }

    public function test_the_receptionist_default_now_includes_the_student_count_through_students_view(): void
    {
        // G-3 gave the front desk students.view, so the count is theirs legitimately; nothing else school-wide is.
        $this->actingAsRole('receptionist');
        $html = $this->dashboard()->getContent();

        $this->assertEqualsCanonicalizing(['students', 'guardians'], $this->tiles($html));
        $this->assertSame(['students-by-class'], $this->widgets($html));   // the one chart that is about students
    }

    public function test_the_activity_feed_only_names_things_the_user_may_open(): void
    {
        AdmissionEnquiry::create(['name' => 'Private Enquirer', 'phone' => '01711111111', 'enquiry_date' => now()->toDateString()]);
        $service = app(DashboardService::class);

        $this->as([]);
        $this->assertSame([], $service->recentActivity(6, auth()->user()));
        $this->dashboard()->assertDontSee('Private Enquirer');

        $this->as(['front_office.view']);
        $this->assertStringContainsString('Private Enquirer', collect($service->recentActivity(6, auth()->user()))->pluck('text')->implode('|'));
        $this->dashboard()->assertSee('Private Enquirer');
    }

    public function test_the_setup_checklist_only_offers_steps_the_user_may_perform(): void
    {
        $this->as([]);
        $this->dashboard()->assertDontSee(__('ui.onboarding_title'));

        $this->as(['academic.create', 'students.create']);
        $this->dashboard()->assertSee(__('ui.onboarding_title'));
    }
}
