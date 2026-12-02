<?php

namespace Tests\Feature;

use App\Models\MenuPin;
use App\Models\User;
use App\Support\MenuPins;
use App\Support\SidebarNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pinned pages ("favourites"): per user, only pages that user can open, capped, in the order pinned, and drawn
 * in the sidebar, the top-bar star's page marker, the dashboard and the phone More page.
 */
class MenuPinsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function toggle(string $key)
    {
        return $this->postJson(route('pins.toggle'), ['key' => $key]);
    }

    private function nobody(): User
    {
        Role::findOrCreate('nobody', 'web');
        $u = User::create(['name' => 'Nobody', 'username' => 'nobody', 'password' => bcrypt('x'), 'is_active' => true]);
        $u->assignRole('nobody');

        return $u;
    }

    public function test_a_guest_cannot_pin_or_list(): void
    {
        $this->getJson(route('pins.index'))->assertUnauthorized();
        $this->postJson(route('pins.toggle'), ['key' => 'fees:fee_collect'])->assertUnauthorized();
    }

    public function test_pinning_toggles_and_returns_the_whole_list(): void
    {
        $user = $this->actingAsRole('super-admin');

        $this->toggle('fees:fee_collect')->assertOk()
            ->assertJsonPath('pinned', true)
            ->assertJsonPath('pins.0.key', 'fees:fee_collect')
            ->assertJsonPath('pins.0.url', route('fees.collect.index'));
        $this->assertSame(1, MenuPin::where('user_id', $user->id)->count());

        $this->toggle('fees:fee_collect')->assertOk()->assertJsonPath('pinned', false)->assertJsonPath('pins', []);
        $this->assertSame(0, MenuPin::where('user_id', $user->id)->count());
    }

    public function test_pins_keep_the_order_they_were_pinned_and_a_repinned_page_goes_last(): void
    {
        $this->actingAsRole('super-admin');
        foreach (['fees:fee_collect', 'students:all_students', 'timetable:class_routine'] as $key) {
            $this->toggle($key)->assertOk();
        }
        $this->assertSame(['fees:fee_collect', 'students:all_students', 'timetable:class_routine'], $this->getJson(route('pins.index'))->json('pins.*.key'));

        $this->toggle('fees:fee_collect');   // unpin
        $this->toggle('fees:fee_collect');   // pin again
        $this->assertSame(['students:all_students', 'timetable:class_routine', 'fees:fee_collect'], $this->getJson(route('pins.index'))->json('pins.*.key'));
    }

    public function test_a_pin_is_one_users_own(): void
    {
        $this->actingAsRole('super-admin');
        $this->toggle('fees:fee_collect')->assertOk();

        $other = User::create(['name' => 'Second', 'username' => 'second-admin', 'password' => bcrypt('x'), 'is_active' => true]);
        $other->assignRole('super-admin');
        $this->actingAs($other);

        $this->assertSame([], $this->getJson(route('pins.index'))->json('pins'));
    }

    public function test_something_that_is_not_a_menu_page_cannot_be_pinned(): void
    {
        $this->actingAsRole('super-admin');

        $this->toggle('nope:nothing')->assertStatus(422)->assertJsonValidationErrors('key');
        $this->postJson(route('pins.toggle'), [])->assertStatus(422)->assertJsonValidationErrors('key');
        $this->assertSame(0, MenuPin::count());
    }

    public function test_a_page_the_user_may_not_open_cannot_be_pinned_and_a_pin_that_lost_access_is_hidden_not_deleted(): void
    {
        $nobody = $this->nobody();
        $this->actingAs($nobody);

        // Refused exactly like a nonexistent page, so keys cannot be probed.
        $this->toggle('fees:fee_collect')->assertStatus(422)->assertJsonPath('errors.key.0', __('pn.unknown'));

        // A pin from when they had access: no longer shown...
        MenuPin::create(['user_id' => $nobody->id, 'pin_key' => 'fees:fee_collect', 'position' => 1]);
        $this->assertSame([], $this->getJson(route('pins.index'))->json('pins'));
        // ...but still there, so it comes back if access does.
        $this->assertSame(1, MenuPin::where('user_id', $nobody->id)->count());
    }

    public function test_at_most_eight_pages_can_be_pinned(): void
    {
        $this->actingAsRole('super-admin');
        $keys = collect(app(SidebarNav::class)->searchIndex())->pluck('key')->take(MenuPins::MAX + 1)->all();

        foreach (array_slice($keys, 0, MenuPins::MAX) as $key) {
            $this->toggle($key)->assertOk();
        }

        $this->toggle($keys[MenuPins::MAX])->assertStatus(422)->assertJsonPath('errors.key.0', __('pn.limit', ['n' => MenuPins::MAX]));
        $this->assertSame(MenuPins::MAX, MenuPin::count());

        // Unpinning one makes room.
        $this->toggle($keys[0])->assertOk();
        $this->toggle($keys[MenuPins::MAX])->assertOk()->assertJsonPath('pinned', true);
    }

    public function test_every_menu_page_has_its_own_stable_key_even_where_slugs_repeat(): void
    {
        $this->actingAsRole('super-admin');
        $index = collect(app(SidebarNav::class)->searchIndex());

        $this->assertSame($index->count(), $index->pluck('key')->unique()->count(), "'exams', 'results', 'summary' exist in two groups: the key must tell them apart");
        $this->assertTrue($index->pluck('key')->contains('examination:exams'));
        $this->assertTrue($index->pluck('key')->contains('online_exam:exams'));
    }

    // ---- where they show ----------------------------------------------------------------------

    public function test_the_page_says_which_menu_page_it_is_so_the_star_can_appear(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('fees.collect.index'))->assertOk()->assertSee('data-pin-key="fees:fee_collect"', false);
        // A page that is not in the menu has no key, so the star stays hidden.
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('data-pin-key=', false);
    }

    public function test_the_sidebar_shows_pinned_pages_and_marks_the_current_one(): void
    {
        $this->actingAsRole('super-admin');

        // Nothing pinned: the block is there (the script fills it later) but hidden.
        $this->assertMatchesRegularExpression('/id="esPinsWrap"\s+hidden/', $this->get(route('dashboard'))->getContent());

        $this->toggle('fees:fee_collect')->assertOk();

        $html = $this->get(route('fees.collect.index'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="esPinsWrap"\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/<div class="pin-row">\s*<a href="[^"]*\/fees\/collect" class="active">/', $html, 'the pinned link is highlighted on its own page');
        $this->assertStringContainsString('data-pin-toggle="fees:fee_collect"', $html);
    }

    public function test_the_dashboard_and_phone_more_page_have_somewhere_to_show_pins(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('dashboard'))->assertOk()->assertSee('data-pin-strip="chips"', false);
        $this->get(route('more.index'))->assertOk()->assertSee('data-pin-strip="rows"', false);
    }

    public function test_the_pins_reach_the_page_script_and_the_search_overlay(): void
    {
        $this->actingAsRole('super-admin');
        $this->toggle('fees:fee_collect')->assertOk();

        $html = $this->get(route('dashboard'))->getContent();
        $this->assertStringContainsString('id="esPinsData"', $html);
        $this->assertStringContainsString('&quot;key&quot;:&quot;fees:fee_collect&quot;', $html, 'the first paint already knows the pins');
        // The URL travels inside a JSON attribute, so its slashes are JSON-escaped (JSON.parse reads them back).
        $this->assertStringContainsString(e(str_replace('/', '\/', route('pins.toggle'))), $html);
        $this->assertStringContainsString('window.EsPins', $html);
    }

    public function test_the_search_index_does_not_leak_pin_internals(): void
    {
        $this->actingAsRole('super-admin');

        $first = $this->getJson(route('search.pages'))->json('0');

        $this->assertArrayNotHasKey('key', $first);
        $this->assertArrayNotHasKey('active', $first);
    }

    public function test_the_three_languages_have_the_same_pin_keys(): void
    {
        $en = array_keys(trans('pn', [], 'en'));
        $this->assertSame($en, array_keys(trans('pn', [], 'bn')));
        $this->assertSame($en, array_keys(trans('pn', [], 'ar')));
        $this->assertNotSame(trans('pn.pinned', [], 'en'), trans('pn.pinned', [], 'bn'));
    }
}
