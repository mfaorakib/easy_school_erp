<?php

namespace Modules\DownloadCenter\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\DownloadCenter\Models\ContentType;
use Modules\DownloadCenter\Models\DownloadContent;
use Tests\TestCase;

/** Contents and content types follow the system-wide trash contract (see Fees FeeGroupTrashTest). */
class DownloadCenterTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        $this->actingAsRole('super-admin');
    }

    private function content(string $title = 'Zebra paper'): DownloadContent
    {
        return DownloadContent::create(['title' => $title, 'external_url' => 'https://example.com/x', 'is_published' => true]);
    }

    public function test_content_lifecycle(): void
    {
        $c = $this->content();

        $this->delete(route('downloadcenter.contents.destroy', $c))->assertRedirect();
        $this->assertSoftDeleted($c);
        $this->get(route('downloadcenter.contents.index'))->assertViewHas('contents', fn ($p) => $p->total() === 0);
        $this->get(route('downloadcenter.contents.index', ['trashed' => 1]))->assertViewHas('contents', fn ($p) => $p->total() === 1 && $p->first()->is($c));

        $this->post(route('downloadcenter.contents.restore', $c->id))->assertRedirect();
        $this->assertNotSoftDeleted($c);

        $this->delete(route('downloadcenter.contents.force', $c->id))->assertSessionHas('error');
        $c->delete();
        $this->delete(route('downloadcenter.contents.force', $c->id))->assertSessionHas('status');
        $this->assertNull(DownloadContent::withTrashed()->find($c->id));
    }

    public function test_type_lifecycle(): void
    {
        $t = ContentType::create(['name' => 'Syllabus', 'is_active' => true]);

        $this->delete(route('downloadcenter.types.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);
        $this->get(route('downloadcenter.types.index', ['trashed' => 1]))->assertViewHas('types', fn ($p) => $p->total() === 1);

        $this->post(route('downloadcenter.types.restore', $t->id))->assertRedirect();
        $this->assertNotSoftDeleted($t);

        $t->delete();
        $this->delete(route('downloadcenter.types.force', $t->id))->assertSessionHas('status');
        $this->assertNull(ContentType::withTrashed()->find($t->id));
    }

    public function test_bulk_actions(): void
    {
        $a = $this->content('A');
        $b = $this->content('B');

        $this->post(route('downloadcenter.contents.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('downloadcenter.contents.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('downloadcenter.contents.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(DownloadContent::withTrashed()->find($b->id));

        $this->post(route('downloadcenter.types.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_lists_are_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->content(sprintf('Paper %02d', $i));
            ContentType::create(['name' => sprintf('Type %02d', $i)]);
        }

        $this->get(route('downloadcenter.contents.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 25');
        $this->get(route('downloadcenter.contents.index', ['q' => 'Paper 07']))->assertOk()->assertSee('Paper 07')->assertDontSee('Paper 08');
        $this->get(route('downloadcenter.types.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
        $this->get(route('downloadcenter.center.index', ['per_page' => 10]))->assertOk()->assertSee('Showing 1–10 of 25');
    }

    public function test_a_user_without_delete_permission_cannot_trash_or_force_delete(): void
    {
        $c = $this->content();
        $t = ContentType::create(['name' => 'Syllabus']);
        $this->actingAsRole('teacher'); // download_center.view only

        $this->delete(route('downloadcenter.contents.destroy', $c))->assertForbidden();
        $this->post(route('downloadcenter.contents.restore', $c->id))->assertForbidden();
        $this->delete(route('downloadcenter.contents.force', $c->id))->assertForbidden();
        $this->post(route('downloadcenter.contents.bulk'), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
        $this->delete(route('downloadcenter.types.destroy', $t))->assertForbidden();
        $this->get(route('downloadcenter.contents.create'))->assertForbidden();
    }

    public function test_a_type_name_must_be_unique_and_the_active_flag_is_saved(): void
    {
        ContentType::create(['name' => 'Syllabus']);

        $this->post(route('downloadcenter.types.store'), ['name' => 'Syllabus'])->assertSessionHasErrors('name');

        $this->post(route('downloadcenter.types.store'), ['name' => 'Notes', 'is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(ContentType::where('name', 'Notes')->first()->is_active);
    }

    public function test_content_dates_and_links_are_bounded(): void
    {
        $base = ['title' => 'T', 'external_url' => 'https://example.com'];

        $this->post(route('downloadcenter.contents.store'), $base + ['publish_date' => '9999-12-31'])->assertSessionHasErrors('publish_date');
        $this->post(route('downloadcenter.contents.store'), $base + ['publish_date' => '1900-01-01'])->assertSessionHasErrors('publish_date');
        $this->post(route('downloadcenter.contents.store'), ['title' => 'T', 'external_url' => 'javascript:alert(1)'])->assertSessionHasErrors('external_url');
        $this->post(route('downloadcenter.contents.store'), $base + ['description' => str_repeat('x', 5001)])->assertSessionHasErrors('description');
    }

    public function test_an_entry_with_no_audience_ticked_is_visible_to_everyone_and_unticking_on_edit_clears_it(): void
    {
        $this->post(route('downloadcenter.contents.store'), ['title' => 'Open', 'external_url' => 'https://example.com', 'audiences' => ['teacher']])->assertSessionHasNoErrors();
        $c = DownloadContent::where('title', 'Open')->firstOrFail();
        $this->assertSame(['teacher'], $c->audiences);

        $this->put(route('downloadcenter.contents.update', $c), ['title' => 'Open', 'external_url' => 'https://example.com'])->assertSessionHasNoErrors();
        $this->assertNull($c->fresh()->audiences);
    }

    public function test_every_page_renders(): void
    {
        $c = $this->content('Syllabus');
        $t = ContentType::create(['name' => 'Syllabus type']);

        foreach ([
            route('downloadcenter.center.index'),
            route('downloadcenter.contents.index'),
            route('downloadcenter.contents.index', ['trashed' => 1]),
            route('downloadcenter.contents.create'),
            route('downloadcenter.contents.show', $c),
            route('downloadcenter.contents.edit', $c),
            route('downloadcenter.types.index'),
            route('downloadcenter.types.index', ['trashed' => 1]),
            route('downloadcenter.types.create'),
            route('downloadcenter.types.show', $t),
            route('downloadcenter.types.edit', $t),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
