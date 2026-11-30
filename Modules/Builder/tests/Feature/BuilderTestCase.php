<?php

namespace Modules\Builder\Tests\Feature;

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
}
