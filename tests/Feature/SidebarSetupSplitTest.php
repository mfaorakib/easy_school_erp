<?php

namespace Tests\Feature;

use App\Support\SidebarNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Settings\Services\SidebarPositionService;
use Tests\TestCase;

/**
 * "Daily work first, setup below": each big menu group lists the pages a clerk opens every day first and tucks
 * the set-once ones (masters, templates, rules) under a collapsed "Setup" heading - in the sidebar and on the
 * phone "More" page - without ever hiding a page, reshuffling an admin's own order, or splitting a group that is
 * all one kind.
 */
class SidebarSetupSplitTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** The rendered group (as the sidebar gets it) for a group key, or null. */
    private function group(string $key): ?array
    {
        $nav = app(SidebarNav::class);
        foreach ($nav->visibleSections() as $section) {
            foreach ($nav->renderableSubgroups($section) as $g) {
                if ($g['key'] === $key) {
                    return $g;
                }
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private function slugs(array $group): array
    {
        return array_column($group['links'], 0);
    }

    /** The sidebar HTML of one sub-group, from its heading to the next one. */
    private function fragment(string $html, string $groupKey): string
    {
        preg_match('/data-group="[^"]*::'.preg_quote($groupKey, '/').'"(.*?)(?=<div class="acc-group sub|<\/aside>)/s', $html, $m);

        return $m[1] ?? '';
    }

    public function test_every_setup_slug_is_a_real_menu_link(): void
    {
        $real = collect(app(SidebarNav::class)->groups())->flatMap(fn ($g) => array_column($g['links'], 0))->unique()->all();

        $this->assertSame([], array_values(array_diff(SidebarNav::SETUP_LINKS, $real)), 'a typo or a removed link would silently never be tucked away');
    }

    public function test_fees_lists_daily_work_first_and_setup_after_with_the_split_point_recorded(): void
    {
        $fees = $this->group('fees');
        $slugs = $this->slugs($fees);

        $this->assertNotNull($fees['setup_from']);
        $daily = array_slice($slugs, 0, $fees['setup_from']);
        $setup = array_slice($slugs, $fees['setup_from']);

        $this->assertSame(['fee_collect', 'confirm_payment', 'fee_assignments', 'fee_receipts', 'student_fines', 'stipend_awards', 'stipend_report'], $daily);
        $this->assertContains('fee_types', $setup);
        $this->assertContains('fee_carry_forward', $setup);
        $this->assertContains('fee_reminders', $setup);
        $this->assertSame([], array_intersect($daily, SidebarNav::SETUP_LINKS));
        $this->assertSame($setup, array_values(array_intersect($setup, SidebarNav::SETUP_LINKS)));
        $this->assertCount(17, $slugs, 'nothing is hidden: the split only reorders');
    }

    public function test_the_original_order_is_kept_inside_each_half(): void
    {
        $raw = array_column(app(SidebarNav::class)->groups()['fees']['links'], 0);
        $fees = $this->group('fees');
        $slugs = $this->slugs($fees);

        $this->assertSame(
            array_values(array_filter($raw, fn ($s) => ! in_array($s, SidebarNav::SETUP_LINKS, true))),
            array_slice($slugs, 0, $fees['setup_from'])
        );
        $this->assertSame(
            array_values(array_filter($raw, fn ($s) => in_array($s, SidebarNav::SETUP_LINKS, true))),
            array_slice($slugs, $fees['setup_from'])
        );
    }

    public function test_a_group_that_is_all_one_kind_is_left_alone(): void
    {
        foreach (['academic' => 'all setup', 'settings' => 'all setup', 'roles' => 'all setup', 'wallet' => 'all daily', 'reports' => 'all daily', 'homework' => 'all daily'] as $key => $why) {
            $g = $this->group($key);
            $this->assertNotNull($g, $key);
            $this->assertNull($g['setup_from'], "$key ($why) is not split");
            $this->assertSame(array_column(app(SidebarNav::class)->groups()[$key]['links'], 0), $this->slugs($g), "$key keeps its own order");
        }
    }

    public function test_an_admin_who_ordered_a_groups_links_by_hand_keeps_their_order(): void
    {
        $raw = array_column(app(SidebarNav::class)->groups()['fees']['links'], 0);
        $mine = array_reverse($raw);
        app(SidebarPositionService::class)->save('fees', $mine, $raw);

        $fees = $this->group('fees');

        $this->assertNull($fees['setup_from'], 'their order is never reshuffled underneath them');
        $this->assertSame($mine, $this->slugs($fees));

        // Other groups are unaffected by it.
        $this->assertNotNull($this->group('students')['setup_from']);
    }

    public function test_the_search_index_and_phone_tabs_still_see_every_page(): void
    {
        $urls = collect(app(SidebarNav::class)->searchIndex())->pluck('url');

        foreach (['fees.types.index', 'fees.masters.index', 'fees.collect.index', 'academic.students.index', 'academic.student-categories.index'] as $route) {
            $this->assertTrue($urls->contains(route($route)), "$route is still searchable");
        }
    }

    // ---- the screens ---------------------------------------------------------------------------

    public function test_the_sidebar_draws_daily_links_then_a_collapsed_setup_block(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();
        $fees = $this->fragment($html, 'fees');

        $this->assertNotSame('', $fees);
        $collect = strpos($fees, route('fees.collect.index'));
        $toggle = strpos($fees, 'nav-setup-toggle');
        $types = strpos($fees, route('fees.types.index'));

        $this->assertNotFalse($collect);
        $this->assertLessThan($toggle, $collect, 'daily work comes before the Setup heading');
        $this->assertLessThan($types, $toggle, 'set-once pages come after it');
        $this->assertMatchesRegularExpression('/<div class="nav-setup "/', $fees, 'collapsed by default');
        $this->assertStringContainsString('<span class="nav-setup-n">10</span>', $fees, 'the heading says how many pages are tucked away');
    }

    public function test_setup_opens_by_itself_when_you_are_on_a_page_inside_it(): void
    {
        $inside = $this->fragment($this->get(route('fees.types.index'))->assertOk()->getContent(), 'fees');
        $this->assertStringContainsString('<div class="nav-setup open"', $inside);
        $this->assertStringContainsString('aria-expanded="true"', $inside);

        $outside = $this->fragment($this->get(route('fees.collect.index'))->assertOk()->getContent(), 'fees');
        $this->assertStringNotContainsString('nav-setup open', $outside);
    }

    public function test_the_phone_more_page_has_the_same_split(): void
    {
        // Only the page body: the same HTML also carries the desktop sidebar (hidden on a phone) with these links.
        $full = $this->get(route('more.section', 'finance'))->assertOk()->getContent();
        // Match the tag's start only: it may carry a data-pin-key on a menu page. And never fall back to the whole page
        // (strpos false -> 0), which would include the sidebar and make every position meaningless.
        $mainAt = strpos($full, '<main class="content"');
        $this->assertNotFalse($mainAt, 'the page body is found');
        $html = substr($full, $mainAt);

        $details = strpos($html, '<details class="more-setup"');
        $this->assertNotFalse($details);
        $this->assertLessThan($details, strpos($html, route('fees.collect.index')), 'daily pages above the Setup block');
        $this->assertGreaterThan($details, strpos($html, route('fees.types.index')), 'set-once pages inside it');
        $this->assertStringContainsString(e(__('nv.setup_title')), $html, 'the title carries an ampersand, which the page escapes');
        $this->assertStringNotContainsString('<details class="more-setup" open>', $html, 'collapsed: this page is not itself one of the setup pages');
    }

    public function test_the_three_languages_have_the_same_menu_keys(): void
    {
        $en = array_keys(trans('nv', [], 'en'));
        $this->assertSame($en, array_keys(trans('nv', [], 'bn')));
        $this->assertSame($en, array_keys(trans('nv', [], 'ar')));
        $this->assertNotSame(trans('nv.setup', [], 'en'), trans('nv.setup', [], 'bn'));
    }
}
