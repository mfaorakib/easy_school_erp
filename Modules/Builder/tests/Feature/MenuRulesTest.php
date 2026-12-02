<?php

namespace Modules\Builder\Tests\Feature;

use Modules\Builder\Models\CmsMenu;
use Modules\Builder\Models\CmsMenuItem;

/**
 * Menus: what an item may point at, and what the public site makes of it.
 *
 * Found by using the screen: a javascript: URL was accepted and printed into
 * the header, an item could be saved with neither a page nor a URL, a link to a
 * draft page was a 404 for every visitor, and a link to a deleted page quietly
 * became a "#" that does nothing.
 */
class MenuRulesTest extends BuilderTestCase
{
    private CmsMenu $header;

    protected function setUp(): void
    {
        parent::setUp();
        $this->header = CmsMenu::create(['location' => 'header', 'title' => 'Main Menu']);
        CmsMenu::create(['location' => 'footer', 'title' => 'Footer Menu']);
    }

    private function add(array $data, ?CmsMenu $menu = null)
    {
        return $this->postJson(route('builder.menus.items.add', $menu ?? $this->header), $data);
    }

    public function test_an_item_needs_a_page_or_a_url(): void
    {
        $this->add(['label' => 'Nowhere'])->assertStatus(422)->assertJsonValidationErrors('url');

        $this->assertSame(0, CmsMenuItem::count());
    }

    public function test_script_capable_urls_are_refused(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.example/x'] as $url) {
            $this->add(['label' => 'Bad', 'url' => $url])->assertStatus(422)->assertJsonValidationErrors('url');
        }

        foreach (['https://example.com/a?b=1', '/p/contact', '#top', 'mailto:a@b.test', 'tel:+8801711000000'] as $url) {
            $this->add(['label' => 'Good '.$url, 'url' => $url])->assertRedirect();
        }
    }

    public function test_limits_are_validated_not_left_to_the_database(): void
    {
        $this->add(['label' => str_repeat('l', 121), 'url' => '/x'])->assertStatus(422)->assertJsonValidationErrors('label');
        $this->add(['label' => 'L', 'url' => '/'.str_repeat('u', 255)])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->add(['label' => ['x'], 'url' => '/x'])->assertStatus(422);
        $this->add(['label' => 'L', 'page_id' => 'abc'])->assertStatus(422);
        $this->add(['label' => 'L', 'page_id' => 99999])->assertStatus(422)->assertJsonValidationErrors('page_id');
        $this->add(['label' => str_repeat('l', 120), 'url' => '/x'])->assertRedirect();
    }

    public function test_a_draft_or_deleted_page_cannot_be_linked(): void
    {
        $draft = $this->page('Draft', published: false);
        $gone = $this->page('Gone');
        $gone->delete();

        $this->add(['label' => 'D', 'page_id' => $draft->id])->assertStatus(422)->assertJsonValidationErrors('page_id');
        $this->add(['label' => 'G', 'page_id' => $gone->id])->assertStatus(422)->assertJsonValidationErrors('page_id');
        $this->assertSame(0, CmsMenuItem::count());
    }

    public function test_a_page_link_is_shown_and_its_url_is_the_pages(): void
    {
        $page = $this->page('About');

        // CMS-2: a page and a URL together used to be accepted, with one silently ignored.
        $this->add(['label' => 'About us', 'page_id' => $page->id, 'url' => '/ignored'])
            ->assertStatus(422)->assertJsonValidationErrors('url');
        $this->add(['label' => 'About us', 'page_id' => $page->id])->assertRedirect();

        $item = CmsMenuItem::firstOrFail();
        $this->assertSame(url('/p/about'), $item->href());
    }

    public function test_items_that_lead_nowhere_are_left_off_the_public_site(): void
    {
        $live = $this->page('Live');
        $page = $this->page('Soon');
        $deleted = $this->page('Removed');

        foreach ([
            ['Live link', $live->id, null],
            ['Draft link', $page->id, null],
            ['Deleted link', $deleted->id, null],
            ['Plain url', null, '/p/live'],
        ] as [$label, $pageId, $url]) {
            CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => $label, 'page_id' => $pageId, 'url' => $url, 'position' => 1]);
        }
        // Stored before the form validated it:
        CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Script link', 'url' => 'javascript:alert(1)', 'position' => 2]);
        CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Empty link', 'position' => 3]);

        $page->update(['is_published' => false]);
        $deleted->delete();
        $this->asVisitor();

        $html = $this->get('/p/live')->assertOk()->getContent();

        $this->assertStringContainsString('>Live link</a>', $html);
        $this->assertStringContainsString('>Plain url</a>', $html);
        $this->assertStringNotContainsString('Draft link', $html);
        $this->assertStringNotContainsString('Deleted link', $html);
        $this->assertStringNotContainsString('Script link', $html);
        $this->assertStringNotContainsString('Empty link', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_an_existing_link_may_stay_when_its_page_becomes_a_draft_but_is_flagged(): void
    {
        $page = $this->page('Later');
        $item = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Later', 'page_id' => $page->id, 'position' => 1]);
        $page->update(['is_published' => false]);

        $this->put(route('builder.menus.items.update', $item), ['label' => 'Later (renamed)', 'page_id' => $page->id])
            ->assertSessionHasNoErrors();

        $this->assertSame('The linked page is a draft', $item->fresh()->problem());
        $this->get(route('builder.menus.index'))->assertOk()->assertSee('The linked page is a draft');
    }

    // --------------------------------------------------------------- Nesting

    public function test_an_item_can_be_placed_under_a_top_level_item(): void
    {
        $parent = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'About', 'url' => '/p/about', 'position' => 1]);

        $this->add(['label' => 'History', 'url' => '/p/history', 'parent_id' => $parent->id])->assertRedirect();

        $child = CmsMenuItem::where('label', 'History')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);
        $this->assertSame(1, $child->position); // first among its siblings, not after every root item
    }

    public function test_nesting_is_limited_to_one_level_within_the_same_menu(): void
    {
        $parent = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'About', 'url' => '/a', 'position' => 1]);
        $child = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Kid', 'url' => '/b', 'parent_id' => $parent->id, 'position' => 1]);
        $footer = CmsMenu::where('location', 'footer')->firstOrFail();

        $this->add(['label' => 'Grandchild', 'url' => '/c', 'parent_id' => $child->id])->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->add(['label' => 'Elsewhere', 'url' => '/c', 'parent_id' => $parent->id], $footer)->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->add(['label' => 'Nowhere', 'url' => '/c', 'parent_id' => 99999])->assertStatus(422);

        // A parent that has sub-items can't itself be moved under something.
        $other = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Other', 'url' => '/o', 'position' => 2]);
        $this->putJson(route('builder.menus.items.update', $parent), ['label' => 'About', 'url' => '/a', 'parent_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_sub_items_appear_in_the_public_header_under_their_parent(): void
    {
        $page = $this->page('Home page');
        $parent = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'About', 'url' => '/p/about', 'position' => 1]);
        CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'History', 'url' => '/p/history', 'parent_id' => $parent->id, 'position' => 1]);
        $this->asVisitor();

        $html = $this->get('/p/'.$page->slug)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<li class="has-sub">\s*<a href="/p/about"[^>]*>About</a>\s*<ul class="submenu">\s*<li><a href="/p/history"[^>]*>History</a>#', $html);
    }

    public function test_removing_a_parent_removes_its_sub_items(): void
    {
        $parent = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'About', 'url' => '/a', 'position' => 1]);
        $child = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'Kid', 'url' => '/b', 'parent_id' => $parent->id, 'position' => 1]);

        $this->delete(route('builder.menus.items.remove', $parent))->assertRedirect();

        $this->assertSoftDeleted($parent);
        $this->assertSoftDeleted($child);
    }

    // ------------------------------------------------------------------ Moving

    public function test_move_swaps_siblings_even_when_positions_are_equal(): void
    {
        $a = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'A', 'url' => '/a', 'position' => 3]);
        $b = CmsMenuItem::create(['menu_id' => $this->header->id, 'label' => 'B', 'url' => '/b', 'position' => 3]);

        $this->post(route('builder.menus.items.move', $b), ['direction' => 'up'])->assertRedirect();

        $this->assertSame(['B', 'A'], $this->header->items()->pluck('label')->all());
        $this->postJson(route('builder.menus.items.move', $b), ['direction' => 'diagonal'])->assertStatus(422);
    }

    public function test_nonexistent_ids_are_404(): void
    {
        $this->postJson(route('builder.menus.items.add', 99999), ['label' => 'x', 'url' => '/x'])->assertNotFound();
        $this->putJson(route('builder.menus.items.update', 99999), ['label' => 'x'])->assertNotFound();
        $this->postJson(route('builder.menus.items.move', 99999), ['direction' => 'up'])->assertNotFound();
        $this->deleteJson(route('builder.menus.items.remove', 99999))->assertNotFound();
    }
}
