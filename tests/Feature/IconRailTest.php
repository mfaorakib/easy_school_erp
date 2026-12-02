<?php

namespace Tests\Feature;

use App\Support\SidebarNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Desktop icon rail: the markup the rail's CSS/JS hang on. (The behaviour itself - collapsing, flyouts, closing on
 * navigation - is script and is checked in a real browser; these guard the contract between the layout and it.)
 */
class IconRailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_the_saved_preference_is_applied_before_the_first_paint(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $head = substr($html, 0, (int) strpos($html, '</head>'));
        $this->assertStringContainsString("localStorage.getItem('es:rail') === '1'", $head, 'read in <head>, so a collapsed menu never flashes open');
        $this->assertStringContainsString("classList.add('es-rail')", $head);
    }

    public function test_the_toggle_sits_beside_the_school_name_and_says_what_it_does(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div class="brand-row">.*?class="brand".*?id="esRailToggle"/s', $html);
        $this->assertStringContainsString('aria-label="'.e(__('rl.collapse')).'"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
    }

    public function test_every_section_names_its_flyout(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();
        $sections = app(SidebarNav::class)->visibleSections();

        $this->assertGreaterThanOrEqual(10, count($sections));
        foreach ($sections as $s) {
            $this->assertStringContainsString('<div class="acc-panel" data-title="'.e($s['label']).'">', $html, "{$s['label']} has a flyout heading");
        }
    }

    public function test_the_pinned_heading_is_a_button_the_rail_can_open_and_names_its_flyout(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<button type="button" class="nav-pins-head" id="esPinsHead"', $html);
        $this->assertStringContainsString('id="esPins" aria-label="'.e(__('pn.pinned')).'" data-title="'.e(__('pn.pinned')).'"', $html);
    }

    public function test_the_rail_is_desktop_only_and_has_its_own_flyout_state(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('id="esRailData"', $html);
        $this->assertStringContainsString('@media (min-width: 901px)', $html);

        // The rail's CSS must be parsed BEFORE the first paint, i.e. in <head>: at the end of the body the sidebar
        // would paint full-width first and then visibly shrink.
        $headEnd = strpos($html, '</head>');
        $this->assertLessThan($headEnd, strpos($html, 'html.es-rail .sidebar{ width:68px; }'), 'rail styles are in <head>');
        // The flyout is keyed on .rail-open, NOT the accordion's .open (which the server sets on every page).
        $this->assertStringContainsString('.acc-group.rail-open > .acc-panel', $html);
        $this->assertStringNotContainsString('html.es-rail .sidebar > .acc-group.open > .acc-panel', $html);
    }

    public function test_the_three_languages_have_the_same_rail_keys(): void
    {
        $en = array_keys(trans('rl', [], 'en'));
        $this->assertSame($en, array_keys(trans('rl', [], 'bn')));
        $this->assertSame($en, array_keys(trans('rl', [], 'ar')));
        $this->assertNotSame(trans('rl.collapse', [], 'en'), trans('rl.collapse', [], 'bn'));
    }
}
