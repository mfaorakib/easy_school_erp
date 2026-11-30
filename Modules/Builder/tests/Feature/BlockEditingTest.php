<?php

namespace Modules\Builder\Tests\Feature;

use Modules\Builder\Models\CmsBlock;
use Modules\Builder\Services\BuilderService;
use Modules\Builder\Support\BlockType;

/**
 * The section editor: what a save may contain, and what the public page makes
 * of whatever is stored.
 *
 * Each of these was found by using the editor: the Tabs block's rich text was
 * the one body never cleaned (the cleaner looked for `fields` where repeaters
 * declare `subfields`), a javascript: Map URL ran on page load, `data=abc` or a
 * text field sent as an array was a 500 (or worse, was stored and then 500'd the
 * public page, the editor and the preview), and a Buttons block grew a blank
 * row on every save.
 */
class BlockEditingTest extends BuilderTestCase
{
    // ---------------------------------------------------------------- Rich text

    public function test_tabs_content_is_cleaned_on_save(): void
    {
        $page = $this->page();
        $block = app(BuilderService::class)->addBlock($page, 'tabs');

        $this->saveBlock($block, ['data' => ['heading' => 'T', 'items' => [
            ['title' => 'One', 'content' => '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">j</a>'],
            ['title' => 'Two', 'content' => '<iframe src="javascript:alert(4)"></iframe><p onclick="x()">c</p>'],
        ]]])->assertOk();

        $stored = json_encode($block->fresh()->data);

        foreach (['<script', 'onerror', 'javascript:', '<iframe', 'onclick'] as $needle) {
            $this->assertStringNotContainsString($needle, $stored);
        }

        $this->assertStringContainsString('<p>ok</p>', $block->fresh()->data['items'][0]['content']);
    }

    public function test_rich_text_and_image_text_bodies_are_cleaned_on_save(): void
    {
        $page = $this->page();
        $rich = app(BuilderService::class)->addBlock($page, 'richtext');
        $imageText = app(BuilderService::class)->addBlock($page, 'image_text');

        $this->saveBlock($rich, ['data' => ['body' => '<p>a</p><script>x</script>']])->assertOk();
        $this->saveBlock($imageText, ['data' => ['body' => '<b onclick="x()">b</b>']])->assertOk();

        $this->assertSame('<p>a</p>', $rich->fresh()->data['body']);
        $this->assertSame('<b>b</b>', $imageText->fresh()->data['body']);
    }

    public function test_a_rich_text_link_with_a_query_string_is_stable_across_saves(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'richtext');
        $body = '<p><a href="https://example.com/?a=1&amp;b=2">go</a></p>';

        $this->saveBlock($block, ['data' => ['body' => $body]])->assertOk();

        // The editor re-submits whatever it was shown.
        foreach (range(1, 3) as $_) {
            $this->saveBlock($block, ['data' => ['body' => $block->fresh()->data['body']]])->assertOk();
        }

        $this->assertSame($body, $block->fresh()->data['body']);
    }

    public function test_unclean_rich_text_already_in_the_table_is_cleaned_when_shown(): void
    {
        // Written before the cleaner covered repeaters - or by hand - so it never went through a save.
        $page = $this->page('Legacy');
        $this->rawBlock($page, 'tabs', ['items' => [
            ['title' => 'T', 'content' => '<p>fine</p><script>window.pwned=1</script><img src=x onerror="window.pwned=2">'],
        ]]);
        $this->rawBlock($page, 'richtext', ['body' => '<p>body</p><iframe src="javascript:alert(1)"></iframe>']);
        $this->asVisitor();

        $html = $this->get('/p/legacy')->assertOk()->getContent();

        $this->assertStringContainsString('<p>fine</p>', $html);
        $this->assertStringNotContainsString('window.pwned', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:alert(1)', $html);
    }

    // -------------------------------------------------------------------- Links

    public function test_script_capable_links_are_refused_on_save(): void
    {
        $page = $this->page();
        $service = app(BuilderService::class);
        $hero = $service->addBlock($page, 'hero');
        $map = $service->addBlock($page, 'map');
        $video = $service->addBlock($page, 'video');
        $buttons = $service->addBlock($page, 'buttons');

        $this->saveBlock($hero, ['data' => ['cta_url' => 'javascript:alert(1)']])->assertStatus(422)->assertJsonValidationErrors('data.cta_url');
        $this->saveBlock($hero, ['data' => ['cta_url' => " JaVa\tScRiPt:alert(1)"]])->assertStatus(422);
        $this->saveBlock($hero, ['data' => ['cta_url' => 'data:text/html,<script>']])->assertStatus(422);
        $this->saveBlock($hero, ['data' => ['cta_url' => '//evil.example/x']])->assertStatus(422);
        $this->saveBlock($map, ['data' => ['embed_url' => 'javascript:parent.pwn()']])->assertStatus(422)->assertJsonValidationErrors('data.embed_url');
        $this->saveBlock($map, ['data' => ['embed_url' => '/relative/path']])->assertStatus(422); // an <iframe> source must be a web address
        $this->saveBlock($video, ['data' => ['video_url' => 'data:video/mp4;base64,AAA']])->assertStatus(422);
        $this->saveBlock($buttons, ['data' => ['items' => [['label' => 'x', 'url' => 'vbscript:x', 'style' => 'primary']]]])->assertStatus(422);
    }

    public function test_ordinary_links_are_accepted(): void
    {
        $page = $this->page();
        $service = app(BuilderService::class);
        $hero = $service->addBlock($page, 'hero');
        $map = $service->addBlock($page, 'map');
        $video = $service->addBlock($page, 'video');

        foreach (['https://example.com/a?b=1&c=2', 'http://example.com', '/p/contact', '#apply', 'mailto:info@school.test', 'tel:+8801711000000', 'contact'] as $url) {
            $this->saveBlock($hero, ['data' => ['cta_url' => $url]])->assertOk();
            $this->assertSame($url, $hero->fresh()->data['cta_url']);
        }

        $this->saveBlock($map, ['data' => ['embed_url' => 'https://www.google.com/maps/embed?pb=1']])->assertOk();
        $this->saveBlock($video, ['data' => ['video_url' => '/storage/video.mp4']])->assertOk();
        $this->saveBlock($video, ['data' => ['video_url' => 'https://youtu.be/abc123']])->assertOk();
    }

    public function test_script_capable_links_already_stored_are_neutralised_when_shown(): void
    {
        $page = $this->page('Links');
        $this->rawBlock($page, 'hero', ['headline' => 'H', 'cta_label' => 'Go', 'cta_url' => 'javascript:alert(1)']);
        $this->rawBlock($page, 'map', ['heading' => 'M', 'embed_url' => 'javascript:parent.pwn()']);
        $this->rawBlock($page, 'buttons', ['items' => [['label' => 'B', 'url' => 'data:text/html,x', 'style' => 'primary']]]);
        $this->asVisitor();

        $html = $this->get('/p/links')->assertOk()->getContent();

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('data:text', $html);
        $this->assertStringContainsString('<div class="map-empty">', $html); // no iframe was printed
        $this->assertStringContainsString('href="#"', $html);
    }

    // ------------------------------------------------------------- Wrong shapes

    public function test_values_of_the_wrong_type_are_refused_not_a_500(): void
    {
        $page = $this->page();
        $service = app(BuilderService::class);
        $heading = $service->addBlock($page, 'heading');
        $features = $service->addBlock($page, 'features');

        $this->saveBlock($heading, ['data' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('data');
        $this->saveBlock($heading, ['data' => ['heading' => 'x'], 'settings' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('settings');
        $this->saveBlock($heading, ['data' => ['heading' => ['x', 'y']]])->assertStatus(422)->assertJsonValidationErrors('data.heading');
        $this->saveBlock($features, ['data' => ['items' => 'abc']])->assertStatus(422)->assertJsonValidationErrors('data.items');
        $this->saveBlock($features, ['data' => ['items' => ['abc']]])->assertStatus(422);
        $this->saveBlock($features, ['data' => ['items' => [['title' => ['x']]]]])->assertStatus(422);
        $this->saveBlock($features, ['data' => ['columns' => '9']])->assertStatus(422);
        $this->saveBlock($heading, ['is_visible' => ['x']])->assertStatus(422);
    }

    public function test_oversized_values_are_refused(): void
    {
        $page = $this->page();
        $service = app(BuilderService::class);
        $heading = $service->addBlock($page, 'heading');
        $richtext = $service->addBlock($page, 'richtext');
        $features = $service->addBlock($page, 'features');

        $this->saveBlock($heading, ['data' => ['heading' => str_repeat('a', 501)]])->assertStatus(422);
        $this->saveBlock($heading, ['data' => ['heading' => str_repeat('a', 500)]])->assertOk();
        $this->saveBlock($richtext, ['data' => ['body' => str_repeat('a', 100001)]])->assertStatus(422);
        $this->saveBlock($features, ['data' => ['items' => array_fill(0, 51, ['title' => 'x'])]])->assertStatus(422);
    }

    public function test_a_refused_save_leaves_the_stored_block_untouched(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'heading');
        $before = $block->fresh()->data;

        $this->saveBlock($block, ['data' => ['heading' => ['x']]])->assertStatus(422);

        $this->assertSame($before, $block->fresh()->data);
    }

    public function test_undeclared_keys_are_dropped_and_values_are_stored_as_text(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'heading');

        $this->saveBlock($block, ['data' => ['heading' => '123', 'eyebrow' => 'E', 'junk' => '<b>x</b>', 'body' => 'not a heading field']])->assertOk();

        $this->assertEquals(['heading' => '123', 'eyebrow' => 'E'], $block->fresh()->data);
    }

    public function test_a_save_without_data_or_settings_keeps_both(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'hero');
        $data = $block->fresh()->data;
        $settings = $block->fresh()->settings;

        $this->saveBlock($block, ['is_visible' => false])->assertOk();

        $this->assertSame($data, $block->fresh()->data);
        $this->assertSame($settings, $block->fresh()->settings);
        $this->assertFalse($block->fresh()->is_visible);
    }

    public function test_every_block_type_renders_publicly_and_in_the_editor_whatever_is_stored(): void
    {
        $page = $this->page('Odd');

        foreach (BlockType::keys() as $type) {
            // Arrays where text belongs, text where rows belong, nonsense settings.
            $fields = collect(BlockType::fields($type))->mapWithKeys(fn ($f) => [
                $f['key'] => ($f['type'] ?? '') === 'repeater' ? 'not rows' : ['an', 'array'],
            ])->all();
            $this->rawBlock($page, $type, $fields, ['bg_color' => ['x'], 'pad_y' => ['y'], 'anchor' => '"><script>', 'bg_image' => "x');}</style>"]);
            $this->rawBlock($page, $type, 'not even an object', 'nor are these settings');
            $this->rawBlock($page, $type, ['items' => [['title' => ['x']], 'str', null, ['link_url' => 'javascript:x']], 'images' => 'x', 'columns' => ['4']], ['bg_type' => 'image', 'bg_image' => 'javascript:alert(1)']);
        }

        $this->get(route('builder.blocks.index', $page))->assertOk();
        $this->get(route('builder.pages.preview', $page))->assertOk();

        $this->asVisitor();
        $html = $this->get('/p/odd')->assertOk()->getContent();

        $this->assertStringNotContainsString('"><script>', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
    }

    // ------------------------------------------------------------ Style settings

    public function test_section_style_settings_are_allow_listed(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'hero');

        $bad = [
            ['bg_color' => 'red;position:fixed;inset:0'],
            ['bg_color' => 'url(x)'],
            ['bg_type' => 'banana'],
            ['pad_y' => 'x" onmouseover="y'],
            ['anchor' => '"><script>'],
            ['overlay' => '5'],
            ['bg_image' => "x');}"],
            ['bg_image' => 'javascript:alert(1)'],
        ];

        foreach ($bad as $settings) {
            $this->saveBlock($block, ['data' => ['headline' => 'H'], 'settings' => $settings])->assertStatus(422);
        }

        $this->saveBlock($block, ['data' => ['headline' => 'H'], 'settings' => [
            'bg_type' => 'color', 'bg_color' => '#ff0000', 'pad_y' => 'sm', 'anchor' => 'about-us', 'overlay' => '0.5', 'soft' => '1',
        ]])->assertOk();
    }

    public function test_style_settings_already_stored_cannot_inject_css_or_markup(): void
    {
        $page = $this->page('Styled');
        $this->rawBlock($page, 'hero', ['headline' => 'H'], [
            'bg_type' => 'color', 'bg_color' => 'red;position:fixed;inset:0;z-index:9999',
            'pad_y' => 'x" onmouseover="alert(1)', 'anchor' => '"><script>alert(1)</script>',
        ]);
        $this->asVisitor();

        $html = $this->get('/p/styled')->assertOk()->getContent();

        $this->assertStringNotContainsString('position:fixed', $html);
        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function test_a_gradient_section_keeps_following_the_brand_colours_until_a_custom_colour_is_chosen(): void
    {
        $page = $this->page('Brand');
        $block = app(BuilderService::class)->addBlock($page, 'hero'); // starter: gradient, no colours of its own

        // What the editor submits with "Custom colours" unticked: the pickers are disabled, so no colours.
        $this->saveBlock($block, ['data' => ['headline' => 'H'], 'settings' => ['bg_type' => 'gradient', 'pad_y' => 'xl', 'align' => 'center', 'text_theme' => 'light']])->assertOk();

        $this->assertArrayNotHasKey('bg_color', $block->fresh()->settings);
        $this->assertStringContainsString('var(--primary),var(--secondary)', $block->fresh()->sectionStyle()['style']);

        $this->saveBlock($block, ['data' => ['headline' => 'H'], 'settings' => ['bg_type' => 'gradient', 'bg_color' => '#112233', 'bg_color2' => '#445566']])->assertOk();

        $this->assertStringContainsString('#112233,#445566', $block->fresh()->sectionStyle()['style']);
    }

    // ------------------------------------------------------------------ Repeaters

    public function test_blank_repeater_rows_are_not_stored_even_though_a_select_always_submits(): void
    {
        $block = app(BuilderService::class)->addBlock($this->page(), 'buttons');

        // Two filled rows plus the editor's spare row: its style select submits "primary" regardless.
        $this->saveBlock($block, ['data' => ['items' => [
            ['label' => 'Apply', 'url' => '/apply', 'style' => 'primary'],
            ['label' => 'More', 'url' => '#', 'style' => 'ghost'],
            ['label' => '', 'url' => '', 'style' => 'primary'],
            ['label' => null, 'url' => null, 'style' => 'primary'],
        ]]])->assertOk();

        $this->assertCount(2, $block->fresh()->data['items']);

        // And saving again does not add one.
        $this->saveBlock($block, ['data' => ['items' => array_merge($block->fresh()->data['items'], [['label' => '', 'url' => '', 'style' => 'primary']])]])->assertOk();
        $this->assertCount(2, $block->fresh()->data['items']);
    }

    public function test_blank_rows_stored_earlier_are_hidden_from_the_editor_and_the_site(): void
    {
        $page = $this->page('Rows');
        $block = $this->rawBlock($page, 'buttons', ['items' => [
            ['label' => 'Apply', 'url' => '/apply', 'style' => 'primary'],
            ['label' => null, 'url' => null, 'style' => 'primary'],
            ['label' => null, 'url' => null, 'style' => 'primary'],
        ]]);

        $this->assertCount(1, $block->get('items'));
    }

    // ------------------------------------------------------- Order / move / add

    public function test_reorder_applies_the_given_order(): void
    {
        $page = $this->page();
        $a = $this->rawBlock($page, 'heading', []);
        $b = $this->rawBlock($page, 'heading', []);
        $c = $this->rawBlock($page, 'heading', []);

        $this->postJson(route('builder.blocks.reorder', $page), ['order' => [$c->id, $a->id, $b->id]])->assertOk();

        $this->assertSame([$c->id, $a->id, $b->id], $page->blocks()->pluck('id')->all());
    }

    public function test_reorder_rejects_non_numeric_ids(): void
    {
        $page = $this->page();
        $this->rawBlock($page, 'heading', []);

        $this->postJson(route('builder.blocks.reorder', $page), ['order' => ['abc', '1']])->assertStatus(422)->assertJsonValidationErrors('order.0');
        $this->postJson(route('builder.blocks.reorder', $page), ['order' => 'abc'])->assertStatus(422);
        $this->postJson(route('builder.blocks.reorder', $page), ['order' => ['9999999999999999999']])->assertStatus(422);
        $this->postJson(route('builder.blocks.reorder', $page), [])->assertStatus(422);
    }

    public function test_reorder_cannot_move_another_pages_blocks_and_never_loses_one(): void
    {
        $pageA = $this->page('A');
        $pageB = $this->page('B');
        $a1 = $this->rawBlock($pageA, 'heading', []);
        $a2 = $this->rawBlock($pageA, 'heading', []);
        $b1 = $this->rawBlock($pageB, 'heading', []);
        $b2 = $this->rawBlock($pageB, 'heading', []);
        $bPositions = $pageB->blocks()->pluck('position', 'id')->all();

        // A's endpoint, naming B's blocks and only one of A's: B is untouched, A keeps both.
        $this->postJson(route('builder.blocks.reorder', $pageA), ['order' => [$b2->id, $b1->id, $a2->id]])->assertOk();

        $this->assertSame($bPositions, $pageB->blocks()->pluck('position', 'id')->all());
        $this->assertSame([$a2->id, $a1->id], $pageA->blocks()->pluck('id')->all());
        $this->assertSame([1, 2], $pageA->blocks()->pluck('position')->all());
    }

    public function test_move_works_even_when_positions_collide_and_rejects_a_bad_direction(): void
    {
        $page = $this->page();
        $a = $this->rawBlock($page, 'heading', []);
        $b = $this->rawBlock($page, 'heading', []);
        CmsBlock::whereIn('id', [$a->id, $b->id])->update(['position' => 5]); // as a duplicate can leave them

        $this->post(route('builder.blocks.move', $b), ['direction' => 'up'])->assertRedirect();
        $this->assertSame([$b->id, $a->id], $page->blocks()->pluck('id')->all());

        $this->postJson(route('builder.blocks.move', $b), ['direction' => 'sideways'])->assertStatus(422);
        $this->postJson(route('builder.blocks.move', $b), [])->assertStatus(422);
    }

    public function test_an_unknown_block_type_is_an_error_and_adds_nothing(): void
    {
        $page = $this->page();

        $this->from(route('builder.blocks.index', $page))
            ->post(route('builder.blocks.store', $page), ['type' => 'nonexistent'])
            ->assertSessionHasErrors('type');

        // A validation error, which the admin layout shows as an error toast - not
        // the success toast the old redirect used.
        $this->assertSame(0, $page->blocks()->count());
    }

    public function test_nonexistent_block_and_page_ids_are_404(): void
    {
        $this->putJson(route('builder.blocks.update', 99999), ['data' => []])->assertNotFound();
        $this->postJson(route('builder.blocks.move', 99999), ['direction' => 'up'])->assertNotFound();
        $this->post(route('builder.blocks.duplicate', 99999))->assertNotFound();
        $this->delete(route('builder.blocks.destroy', 99999))->assertNotFound();
        $this->postJson(route('builder.blocks.reorder', 99999), ['order' => [1]])->assertNotFound();
    }

    // -------------------------------------------------------------- Public layout

    public function test_two_column_grids_have_their_own_style(): void
    {
        $page = $this->page('Grid');
        $this->rawBlock($page, 'features', ['heading' => 'F', 'columns' => '2', 'items' => [['title' => 'a', 'text' => 'b'], ['title' => 'c', 'text' => 'd']]]);
        $this->asVisitor();

        $html = $this->get('/p/grid')->assertOk()->getContent();

        $this->assertStringContainsString('class="grid grid-2"', $html);
        $this->assertStringContainsString('.grid-2{grid-template-columns:repeat(2,minmax(0,1fr))}', $html);
    }

    public function test_long_unbroken_text_is_allowed_to_wrap(): void
    {
        $page = $this->page('Wrap');
        $this->asVisitor();

        $this->get('/p/wrap')->assertOk()->assertSee('overflow-wrap:anywhere', false);
    }
}
