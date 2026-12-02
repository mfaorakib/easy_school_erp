<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MobileTabs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phone navigation: a bottom tab bar (Home + this role's three daily jobs + More) and a "More" page, no drawer.
 */
class MobileTabsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    /** @return array<int, string> */
    private function keys(User $u): array
    {
        $this->actingAs($u);

        return array_column(app(MobileTabs::class)->tabs(), 'key');
    }

    private function nobody(): User
    {
        Role::findOrCreate('nobody', 'web');
        $u = User::create(['name' => 'Nobody', 'username' => 'nobody', 'password' => bcrypt('x'), 'is_active' => true]);
        $u->assignRole('nobody');

        return $u;
    }

    public function test_an_admin_gets_home_admission_fees_attendance_and_more(): void
    {
        $this->assertSame(['home', 'admission', 'fee_collect', 'student_attendance', 'more'], $this->keys($this->actingAsRole('super-admin')));
    }

    public function test_an_accountants_tabs_are_the_money_jobs(): void
    {
        $keys = $this->keys($this->actingAsRole('accountant'));

        $this->assertSame('home', $keys[0]);
        $this->assertSame('fee_collect', $keys[1], 'collecting fees is the accountant\'s first job');
        $this->assertSame('more', end($keys));
        $this->assertNotContains('admission', array_slice($keys, 1, 1));
    }

    public function test_a_teachers_tabs_lead_with_attendance_and_marks(): void
    {
        $keys = $this->keys($this->actingAsRole('teacher'));

        $this->assertContains('student_attendance', $keys);
        $this->assertSame('home', $keys[0]);
        $this->assertSame('more', end($keys));
    }

    public function test_there_are_never_more_than_three_jobs_and_home_and_more_always_bracket_them(): void
    {
        foreach (['super-admin', 'admin', 'accountant', 'teacher', 'receptionist', 'librarian'] as $i => $role) {
            $u = User::create(['name' => $role, 'username' => 'u-'.$role.$i, 'password' => bcrypt('x'), 'is_active' => true]);
            $u->assignRole($role);
            $keys = $this->keys($u);

            $this->assertLessThanOrEqual(5, count($keys), $role);
            $this->assertSame('home', $keys[0], $role);
            $this->assertSame('more', end($keys), $role);
        }
    }

    public function test_a_tab_is_never_offered_for_a_page_the_user_may_not_open(): void
    {
        $this->actingAsRole('super-admin');
        $all = collect($this->getJson(route('search.pages'))->json())->pluck('url');
        $this->assertTrue(collect(app(MobileTabs::class)->tabs())->pluck('url')->every(
            fn ($url) => in_array($url, [route('dashboard'), route('more.index')], true) || $all->contains($url)
        ));

        // Someone with nothing but a login gets only Home and More - no dead tabs.
        $this->assertSame(['home', 'more'], $this->keys($this->nobody()));
    }

    public function test_the_tab_bar_is_on_admin_pages_and_the_drawer_is_hidden_on_phones(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="esTabbar"', false)
            ->assertSee(route('more.index'), false)
            ->assertSee('.sidebar, .sidebar-overlay, .hamburger{ display:none !important; }', false);
    }

    public function test_the_current_page_is_marked_in_the_first_response(): void
    {
        $this->actingAsRole('super-admin');

        // On the dashboard the Home tab is current, and More is not.
        $html = $this->get(route('dashboard'))->getContent();
        preg_match('/<a href="[^"]*\/dashboard" class="es-tab"\s+data-match="[^"]*"\s+aria-current="page"/', $html, $m);
        $this->assertNotEmpty($m, 'Home is the current tab on /dashboard');

        // Longest prefix wins: /more/... is More, never Home.
        $html = $this->get(route('more.index'))->getContent();
        preg_match('/<a href="[^"]*\/more" class="es-tab"\s+data-match="\/more"\s+aria-current="page"/', $html, $m);
        $this->assertNotEmpty($m, 'More is the current tab on /more');
    }

    // ---- the More page -------------------------------------------------------------------------

    public function test_more_lists_every_section_the_sidebar_shows_with_page_counts(): void
    {
        $this->actingAsRole('super-admin');

        $res = $this->get(route('more.index'))->assertOk()->assertSee(__('mt.more_title'));
        $sections = collect(app(\App\Support\SidebarNav::class)->visibleSections());

        $this->assertGreaterThanOrEqual(10, $sections->count());
        foreach ($sections as $s) {
            $res->assertSee(route('more.section', $s['key']), false);
        }
    }

    public function test_a_section_lists_its_groups_and_links(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('more.section', 'finance'))
            ->assertOk()
            ->assertSee(route('fees.collect.index'), false)
            ->assertSee(route('fees.carry.index'), false)
            ->assertSee(route('fees.reminders.edit'), false);
    }

    public function test_an_unknown_section_is_a_404_and_so_is_one_the_user_cannot_see(): void
    {
        $this->actingAsRole('super-admin');
        $this->get(route('more.section', 'no-such-section'))->assertNotFound();

        $this->actingAs($this->nobody());
        $this->get(route('more.section', 'finance'))->assertNotFound();
        $this->get(route('more.index'))->assertOk()->assertDontSee(route('fees.collect.index'), false);
    }

    public function test_a_guest_cannot_open_more(): void
    {
        $this->get(route('more.index'))->assertRedirect(route('login'));
    }

    public function test_the_three_languages_have_the_same_phone_navigation_keys(): void
    {
        $en = array_keys(trans('mt', [], 'en'));
        $this->assertSame($en, array_keys(trans('mt', [], 'bn')));
        $this->assertSame($en, array_keys(trans('mt', [], 'ar')));
        $this->assertNotSame(trans('mt.more', [], 'en'), trans('mt.more', [], 'bn'), 'Bengali is a real translation, not a copy of English');
    }
}
