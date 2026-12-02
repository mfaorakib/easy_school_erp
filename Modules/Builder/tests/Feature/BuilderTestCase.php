<?php

namespace Modules\Builder\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Builder\Models\CmsBlock;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Services\BuilderService;
use Tests\TestCase;

/**
 * Shared set-up for the Builder tests: roles seeded, a super-admin signed in
 * (every Builder route is gated on a permission), and helpers to build a page
 * with blocks without going through the editor.
 */
abstract class BuilderTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    protected function page(string $title = 'Test Page', bool $published = true): CmsPage
    {
        return CmsPage::create([
            'title' => $title,
            'slug' => app(BuilderService::class)->uniqueSlug($title),
            'is_published' => $published,
        ]);
    }

    /** A block written straight to the table, so it can hold data the editor would refuse. */
    protected function rawBlock(CmsPage $page, string $type, mixed $data, mixed $settings = null, bool $visible = true): CmsBlock
    {
        return $page->blocks()->create([
            'type' => $type,
            'position' => (int) $page->blocks()->max('position') + 1,
            'data' => $data,
            'settings' => $settings,
            'is_visible' => $visible,
        ]);
    }

    /** Drop the signed-in admin: what follows is what an anonymous visitor to the public site gets. */
    protected function asVisitor(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** PUT a block the way the editor does (JSON, so a refusal is a 422 and not a redirect). */
    protected function saveBlock(CmsBlock $block, array $payload)
    {
        return $this->putJson(route('builder.blocks.update', $block), $payload);
    }

    /**
     * The system-wide trash contract for a list that uses ManagesTrash: delete -> trash tab ->
     * restore -> force (only from the trash), bulk actions, a paginated and numbered list, and a
     * user without the permission turned away. Shaped like Fees' FeeGroupTrashTest.
     *
     * @param  string  $prefix  route prefix, e.g. "builder.sliders" (needs .index .destroy .restore .force .bulk)
     * @param  string  $var  the view variable holding the paginator
     * @param  callable(int):Model  $make  builds the nth record
     */
    protected function assertTrashContract(string $prefix, string $var, callable $make): void
    {
        $a = $make(1);
        $b = $make(2);
        $c = $make(3);

        $this->delete(route("$prefix.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$prefix.index"))->assertOk()->assertViewHas($var, fn ($p) => $p->total() === 2);
        $this->get(route("$prefix.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => $p->total() === 1 && $p->first()->is($a));

        // A live record cannot be deleted for good; a trashed one can come back.
        $this->delete(route("$prefix.force", $b->id))->assertSessionHas('error');
        $this->assertNotNull($b::find($b->id));
        $this->post(route("$prefix.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $a->delete();
        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('status');
        $this->assertNull($a::withTrashed()->find($a->id));

        // Bulk.
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->assertSoftDeleted($c);
        $this->post(route("$prefix.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($c::withTrashed()->find($c->id));
        $this->post(route("$prefix.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');

        // Pagination + serial numbers continue across pages.
        foreach (range(4, 26) as $i) {
            $make($i);
        }
        $total = $b::count(); // 24: b + 23 new
        $this->get(route("$prefix.index", ['per_page' => 10, 'page' => 2]))->assertOk()
            ->assertSee('Showing 11–20 of '.$total);

        // A user without the permission cannot touch any of it.
        $this->actingAsRole('teacher');
        $this->delete(route("$prefix.destroy", $b))->assertForbidden();
        $this->post(route("$prefix.restore", $b->id))->assertForbidden();
        $this->delete(route("$prefix.force", $b->id))->assertForbidden();
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]])->assertForbidden();
    }
}
