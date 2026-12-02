<?php

namespace Modules\Builder\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Builder\Models\CmsMenu;
use Modules\Builder\Models\CmsMenuItem;
use Modules\Builder\Models\Message;
use Modules\Builder\Models\Slider;
use Modules\Builder\Models\Testimonial;

/**
 * The website admin screens on the shared UI kit: every page renders, and each list honours the
 * trash contract (soft delete, restore, delete for good, bulk, pagination, permissions).
 */
class AdminScreensTest extends BuilderTestCase
{
    private ?string $diskRoot = null;

    /**
     * A private "public" disk. Storage::fake('public') shares one folder with every other test
     * running at the same time (other suites empty it mid-test), so this one gets its own.
     */
    private function ownDisk(): void
    {
        $this->diskRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'a10_public_'.uniqid();
        File::ensureDirectoryExists($this->diskRoot);
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
    }

    protected function tearDown(): void
    {
        if ($this->diskRoot) {
            File::deleteDirectory($this->diskRoot);
        }

        parent::tearDown();
    }

    private function menu(string $location = 'header'): CmsMenu
    {
        return CmsMenu::firstOrCreate(['location' => $location], ['title' => ucfirst($location).' Menu']);
    }

    private function item(string $label, array $over = []): CmsMenuItem
    {
        return CmsMenuItem::create($over + [
            'menu_id' => $this->menu()->id, 'label' => $label, 'url' => '/x', 'position' => (int) CmsMenuItem::max('position') + 1,
        ]);
    }

    private function slider(int $i = 1, array $over = []): Slider
    {
        return Slider::create($over + ['title' => "Slide $i", 'position' => $i, 'is_active' => true]);
    }

    private function testimonial(int $i = 1): Testimonial
    {
        return Testimonial::create(['name' => "Parent $i", 'quote' => "Great school $i", 'rating' => 5, 'position' => $i, 'is_active' => true]);
    }

    private function message(int $i = 1): Message
    {
        return Message::create(['type' => 'contact', 'name' => "Sender $i", 'email' => "s$i@mail.test", 'subject' => "Subject $i", 'body' => 'Hello']);
    }

    // ------------------------------------------------------------------ Smoke

    public function test_every_admin_page_renders(): void
    {
        $page = $this->page('About us');
        $this->rawBlock($page, 'hero', ['headline' => 'Hi']);
        $item = $this->item('About', ['page_id' => $page->id, 'url' => null]);
        $slider = $this->slider();
        $testimonial = $this->testimonial();
        $message = $this->message();

        foreach ([
            route('builder.pages.index'), route('builder.pages.index', ['trashed' => 1, 'status' => 'draft', 'q' => 'x']),
            route('builder.pages.create'), route('builder.pages.show', $page), route('builder.pages.edit', $page),
            route('builder.blocks.index', $page), route('builder.pages.preview', $page),
            route('builder.menus.index'), route('builder.menus.index', ['trashed' => 1, 'menu' => 'footer']),
            route('builder.menus.create'), route('builder.menus.create', ['menu' => 'footer']),
            route('builder.menus.show', $item), route('builder.menus.edit', $item),
            route('builder.sliders.index'), route('builder.sliders.index', ['trashed' => 1]),
            route('builder.sliders.create'), route('builder.sliders.show', $slider), route('builder.sliders.edit', $slider),
            route('builder.testimonials.index'), route('builder.testimonials.index', ['trashed' => 1]),
            route('builder.testimonials.create'), route('builder.testimonials.show', $testimonial), route('builder.testimonials.edit', $testimonial),
            route('builder.messages.index'), route('builder.messages.index', ['trashed' => 1, 'type' => 'subscribe']),
            route('builder.messages.show', $message),
            route('builder.settings.edit'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_teacher_cannot_open_the_website_admin(): void
    {
        $this->actingAsRole('teacher');

        foreach ([route('builder.pages.index'), route('builder.menus.index'), route('builder.menus.create'), route('builder.sliders.index'),
            route('builder.testimonials.index'), route('builder.messages.index'), route('builder.settings.edit')] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    // ------------------------------------------------------- Trash contracts

    public function test_pages_follow_the_trash_contract(): void
    {
        $this->assertTrashContract('builder.pages', 'pages', fn ($i) => $this->page("Page $i"));
    }

    public function test_menu_items_follow_the_trash_contract(): void
    {
        $this->assertTrashContract('builder.menus', 'items', fn ($i) => $this->item("Item $i"));
    }

    public function test_sliders_follow_the_trash_contract(): void
    {
        $this->assertTrashContract('builder.sliders', 'sliders', fn ($i) => $this->slider($i));
    }

    public function test_testimonials_follow_the_trash_contract(): void
    {
        $this->assertTrashContract('builder.testimonials', 'testimonials', fn ($i) => $this->testimonial($i));
    }

    public function test_messages_follow_the_trash_contract(): void
    {
        $this->assertTrashContract('builder.messages', 'messages', fn ($i) => $this->message($i));
    }

    public function test_a_trashed_page_leaves_the_site_and_comes_back_on_restore(): void
    {
        $page = $this->page('Admissions');
        $this->get('/p/admissions')->assertOk();

        $this->delete(route('builder.pages.destroy', $page));
        $this->get('/p/admissions')->assertNotFound();

        $this->post(route('builder.pages.restore', $page->id));
        $this->get('/p/admissions')->assertOk();
    }

    // ---------------------------------------------- Files follow the record

    public function test_a_slides_picture_is_kept_while_trashed_and_removed_only_when_deleted_for_good(): void
    {
        $this->ownDisk();
        Storage::disk('public')->put('builder/slide.png', 'x');
        $slider = $this->slider(1, ['image_path' => 'builder/slide.png']);

        $this->delete(route('builder.sliders.destroy', $slider));
        Storage::disk('public')->assertExists('builder/slide.png');

        $this->delete(route('builder.sliders.force', $slider->id));
        Storage::disk('public')->assertMissing('builder/slide.png');
    }

    public function test_a_testimonials_photo_is_removed_only_when_deleted_for_good(): void
    {
        $this->ownDisk();
        Storage::disk('public')->put('builder/face.png', 'x');
        $t = $this->testimonial();
        $t->update(['photo_path' => 'builder/face.png']);

        $this->delete(route('builder.testimonials.destroy', $t));
        Storage::disk('public')->assertExists('builder/face.png');

        $this->delete(route('builder.testimonials.force', $t->id));
        Storage::disk('public')->assertMissing('builder/face.png');
    }

    // ----------------------------------------------------------- Lists

    public function test_lists_search_and_filter(): void
    {
        $this->slider(1, ['title' => 'Welcome back']);
        $this->slider(2, ['title' => 'Open day', 'is_active' => false]);

        $this->get(route('builder.sliders.index', ['q' => 'Welcome']))->assertOk()->assertSee('Welcome back')->assertDontSee('Open day');
        $this->get(route('builder.sliders.index', ['status' => 'inactive']))->assertOk()->assertSee('Open day')->assertDontSee('Welcome back');

        $this->message(1);
        Message::create(['type' => 'subscribe', 'email' => 'reader@mail.test']);
        $this->get(route('builder.messages.index', ['type' => 'subscribe']))->assertOk()->assertSee('reader@mail.test')->assertDontSee('Sender 1');

        $this->page('Published one');
        $this->page('A draft', false);
        $this->get(route('builder.pages.index', ['status' => 'draft']))->assertOk()->assertSee('A draft')->assertDontSee('Published one');
    }

    public function test_browsing_the_trash_does_not_mark_messages_read(): void
    {
        $m = $this->message();
        $m->delete();

        $this->get(route('builder.messages.index', ['trashed' => 1]))->assertOk();
        $this->assertFalse((bool) Message::withTrashed()->find($m->id)->is_read);

        $m->restore();
        $this->get(route('builder.messages.index'))->assertOk();
        $this->assertTrue((bool) $m->fresh()->is_read);
    }

    // ------------------------------------------------------------ Menu items

    public function test_the_menu_item_form_exists_where_the_old_url_404ed(): void
    {
        // M-11: /builder/menus/create used to be a 404 because the form was inline on the list.
        $this->get('/builder/menus/create')->assertOk()->assertSee('name="label"', false)->assertSee('name="page_id"', false);
    }

    public function test_a_menu_item_can_be_created_edited_and_shown_on_its_own_screens(): void
    {
        $page = $this->page('Contact');

        $this->post(route('builder.menus.store'), ['menu' => 'footer', 'label' => 'Reach us', 'page_id' => $page->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('builder.menus.index'));

        $item = CmsMenuItem::where('label', 'Reach us')->firstOrFail();
        $this->assertSame('footer', $item->menu->location);
        $this->assertSame($page->id, $item->page_id);

        $this->get(route('builder.menus.edit', $item))->assertOk()->assertSee('value="Reach us"', false);

        $this->put(route('builder.menus.update', $item), ['label' => 'Contact us', 'url' => '/p/contact', 'open_new_tab' => 1])
            ->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame('Contact us', $item->label);
        $this->assertNull($item->page_id); // no page was sent, so the URL is the link now
        $this->assertSame('/p/contact', $item->url);
        $this->assertTrue($item->open_new_tab);
        $this->assertSame('footer', $item->menu->location); // an edit never moves it to the other menu

        $this->get(route('builder.menus.show', $item))->assertOk()->assertSee('Contact us')->assertSee('/p/contact');
    }

    public function test_a_menu_item_takes_a_page_or_a_url_but_not_both(): void
    {
        $page = $this->page('Contact');

        // CMS-2: both used to be accepted, and one of them was silently ignored.
        $this->postJson(route('builder.menus.store'), ['menu' => 'header', 'label' => 'Both', 'page_id' => $page->id, 'url' => '/elsewhere'])
            ->assertStatus(422)->assertJsonValidationErrors('url');
        $this->postJson(route('builder.menus.items.add', $this->menu()), ['label' => 'Both', 'page_id' => $page->id, 'url' => '/elsewhere'])
            ->assertStatus(422)->assertJsonValidationErrors('url');

        $item = $this->item('Link', ['page_id' => $page->id, 'url' => null]);
        $this->putJson(route('builder.menus.update', $item), ['label' => 'Link', 'page_id' => $page->id, 'url' => '/elsewhere'])
            ->assertStatus(422)->assertJsonValidationErrors('url');

        $this->assertSame(1, CmsMenuItem::count());
    }

    public function test_the_menu_to_add_to_must_be_header_or_footer(): void
    {
        $this->postJson(route('builder.menus.store'), ['menu' => 'sidebar', 'label' => 'X', 'url' => '/x'])->assertStatus(422)->assertJsonValidationErrors('menu');
        $this->postJson(route('builder.menus.store'), ['label' => 'X', 'url' => '/x'])->assertStatus(422)->assertJsonValidationErrors('menu');
    }

    public function test_deleting_a_menu_item_takes_its_sub_items_and_restoring_brings_them_back(): void
    {
        $parent = $this->item('About');
        $child = $this->item('History', ['parent_id' => $parent->id]);

        $this->delete(route('builder.menus.destroy', $parent))->assertRedirect();
        $this->assertSoftDeleted($parent);
        $this->assertSoftDeleted($child);

        // A sub-item can't come back before its parent does.
        $this->post(route('builder.menus.restore', $child->id))->assertSessionHas('error');
        $this->assertSoftDeleted($child);

        $this->post(route('builder.menus.restore', $parent->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($parent);
        $this->assertNotSoftDeleted($child);

        // Bulk delete takes sub-items along too.
        $this->post(route('builder.menus.bulk'), ['action' => 'delete', 'ids' => [$parent->id]]);
        $this->assertSoftDeleted($child);
    }

    public function test_the_menu_list_keeps_each_parent_with_its_sub_items(): void
    {
        $a = $this->item('Alpha');
        $b = $this->item('Beta');
        $this->item('Beta kid', ['parent_id' => $b->id]);
        $this->item('Alpha kid', ['parent_id' => $a->id]);

        $this->get(route('builder.menus.index'))->assertOk()
            ->assertViewHas('items', fn ($p) => $p->pluck('label')->all() === ['Alpha', 'Alpha kid', 'Beta', 'Beta kid']);
    }

    public function test_moving_an_item_from_the_list_still_works(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');

        $this->post(route('builder.menus.items.move', $b), ['direction' => 'up'])->assertRedirect();

        $this->assertSame(['B', 'A'], $this->menu()->items()->pluck('label')->all());
    }

    // ----------------------------------------------------------- CMS-1 slugs

    public function test_a_bangla_title_keeps_its_own_letters_in_the_slug_and_the_page_opens(): void
    {
        $this->post(route('builder.pages.store'), ['title' => 'আমাদের সম্পর্কে', 'is_published' => 1])->assertSessionHasNoErrors();

        $page = \Modules\Builder\Models\CmsPage::firstOrFail();
        $this->assertSame('আমাদের-সম্পর্কে', $page->slug);

        $this->post(route('builder.pages.store'), ['title' => 'আমাদের সম্পর্কে'])->assertSessionHasNoErrors();
        $this->assertSame('আমাদের-সম্পর্কে-2', \Modules\Builder\Models\CmsPage::orderByDesc('id')->firstOrFail()->slug);

        $this->asVisitor();
        $this->get('/p/'.rawurlencode('আমাদের-সম্পর্কে'))->assertOk();
    }

    public function test_slugs_for_other_titles(): void
    {
        $builder = app(\Modules\Builder\Services\BuilderService::class);

        $this->assertSame('about-us', $builder->uniqueSlug('About Us!'));
        $this->assertSame('cafe-menu', $builder->uniqueSlug('Café  Menu'));
        $this->assertSame('admission-2026-ভর্তি', $builder->uniqueSlug('Admission 2026 — ভর্তি'));
        $this->assertSame('page', $builder->uniqueSlug('!!! ???'));
        $this->assertLessThanOrEqual(100, mb_strlen($builder->uniqueSlug(str_repeat('স্কুল ', 60))));
    }

    public function test_a_page_can_be_given_its_own_slug_when_created(): void
    {
        $this->post(route('builder.pages.store'), ['title' => 'Admissions open', 'slug' => 'Join Us'])->assertSessionHasNoErrors();

        $this->assertSame('join-us', \Modules\Builder\Models\CmsPage::firstOrFail()->slug);
    }

    public function test_setting_a_page_as_home_still_works_from_the_list(): void
    {
        $page = $this->page('Start');

        $this->post(route('builder.pages.home', $page))->assertRedirect();

        $this->assertTrue($page->fresh()->is_home);
    }

    // ----------------------------------------------------- CMS-2 contact email

    public function test_the_contact_blocks_email_must_be_an_email(): void
    {
        $page = $this->page('Contact');
        $block = $this->rawBlock($page, 'contact', ['heading' => 'Hi']);

        foreach (['not-an-email', 'a@', 'javascript:alert(1)', 'a b@c.d'] as $bad) {
            $this->saveBlock($block, ['data' => ['email' => $bad]])->assertStatus(422)->assertJsonValidationErrors('data.email');
        }

        $this->saveBlock($block, ['data' => ['email' => 'info@school.test']])->assertOk();
        $this->assertSame('info@school.test', $block->fresh()->get('email'));
    }

    public function test_a_bad_email_already_stored_in_a_contact_block_is_not_printed_as_a_link(): void
    {
        $page = $this->page('Contact');
        $this->rawBlock($page, 'contact', ['heading' => 'Hi', 'email' => 'not-an-email']);
        $this->asVisitor();

        $this->get('/p/contact')->assertOk()->assertDontSee('mailto:not-an-email', false);
    }

    public function test_the_contact_blocks_email_box_is_an_email_input(): void
    {
        $page = $this->page('Contact');
        $this->rawBlock($page, 'contact', ['email' => 'info@school.test']);

        $this->get(route('builder.blocks.index', $page))->assertOk()->assertSee('type="email" name="data[email]"', false);
    }
}
