<?php

namespace Modules\Builder\Tests\Feature;

use Modules\Access\Models\ActivityLog;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Models\Slider;
use Modules\Builder\Models\Testimonial;

/**
 * Pages: slugs, title limits and publishing.
 *
 * Found by using the screens: deleting a page and creating another with the
 * same title was a 500 (the unique slug index still covers the deleted row), a
 * title near the 255-character limit saved and then failed (the activity log's
 * 255-character description overflowed), and an oversized slug was a 500.
 */
class PageRulesTest extends BuilderTestCase
{
    public function test_a_deleted_pages_title_can_be_used_again(): void
    {
        $this->post(route('builder.pages.store'), ['title' => 'Admissions'])->assertSessionHasNoErrors();
        $first = CmsPage::where('title', 'Admissions')->firstOrFail();

        $this->delete(route('builder.pages.destroy', $first))->assertRedirect();
        $this->assertSoftDeleted($first);

        // Used to be a unique-constraint violation on cms_pages.slug.
        $this->post(route('builder.pages.store'), ['title' => 'Admissions'])->assertSessionHasNoErrors();

        $second = CmsPage::where('title', 'Admissions')->firstOrFail();
        $this->assertSame('admissions', $first->slug);
        $this->assertSame('admissions-2', $second->slug);
    }

    public function test_duplicate_titles_get_numbered_slugs(): void
    {
        foreach (range(1, 3) as $_) {
            $this->post(route('builder.pages.store'), ['title' => 'About'])->assertSessionHasNoErrors();
        }

        $this->assertSame(['about', 'about-2', 'about-3'], CmsPage::orderBy('id')->pluck('slug')->all());
    }

    public function test_bangla_titles_get_a_usable_slug(): void
    {
        $this->post(route('builder.pages.store'), ['title' => 'আমাদের স্কুল'])->assertSessionHasNoErrors();

        // CMS-1: the title's own letters stay (it used to be a lossy romanisation, "amader-skul").
        $this->assertSame('আমাদের-স্কুল', CmsPage::firstOrFail()->slug);
    }

    public function test_a_title_over_200_characters_is_refused_not_a_500(): void
    {
        $this->postJson(route('builder.pages.store'), ['title' => str_repeat('a', 201)])
            ->assertStatus(422)->assertJsonValidationErrors('title');

        $this->assertSame(0, CmsPage::count());
    }

    public function test_a_title_at_the_limit_saves_and_is_logged_without_failing(): void
    {
        $title = str_repeat('a', 200);

        $this->post(route('builder.pages.store'), ['title' => $title])->assertSessionHasNoErrors();

        $page = CmsPage::firstOrFail();
        $this->assertSame($title, $page->title);
        $this->assertLessThanOrEqual(100, strlen($page->slug));

        // The audit row exists and fits its column.
        $log = ActivityLog::where('action', 'cms_page.created')->firstOrFail();
        $this->assertLessThanOrEqual(255, mb_strlen($log->description));
    }

    public function test_a_long_title_on_update_is_logged_without_failing(): void
    {
        $page = $this->page('Short');

        $this->put(route('builder.pages.update', $page), ['title' => str_repeat('é', 200), 'is_published' => 1])
            ->assertSessionHasNoErrors();

        $this->assertLessThanOrEqual(255, mb_strlen(ActivityLog::where('action', 'cms_page.updated')->firstOrFail()->description));
    }

    public function test_other_builder_records_never_overflow_the_audit_log_either(): void
    {
        // Built straight through the models: the trait writes the log row on create.
        Slider::create(['title' => str_repeat('s', 255), 'position' => 0, 'is_active' => true]);
        Testimonial::create(['name' => str_repeat('n', 255), 'quote' => 'q', 'rating' => 5, 'position' => 0, 'is_active' => true]);

        $this->assertSame(2, ActivityLog::whereIn('action', ['slider.created', 'testimonial.created'])->count());
        $this->assertSame(0, ActivityLog::whereRaw('CHAR_LENGTH(description) > 255')->count());
    }

    public function test_an_oversized_slug_is_refused_not_a_500(): void
    {
        $page = $this->page('Short');

        $this->putJson(route('builder.pages.update', $page), ['title' => 'Short', 'slug' => str_repeat('a', 300)])
            ->assertStatus(422)->assertJsonValidationErrors('slug');
    }

    public function test_a_slug_is_normalised_and_kept_unique_on_update(): void
    {
        $a = $this->page('Alpha');
        $b = $this->page('Beta');

        $this->put(route('builder.pages.update', $b), ['title' => 'Beta', 'slug' => 'ALPHA', 'is_published' => 1]);

        $this->assertSame('alpha-2', $b->fresh()->slug);
        $this->assertSame('alpha', $a->fresh()->slug);
    }

    public function test_an_overlong_meta_description_is_refused(): void
    {
        $this->postJson(route('builder.pages.store'), ['title' => 'X', 'meta_description' => str_repeat('m', 256)])
            ->assertStatus(422)->assertJsonValidationErrors('meta_description');
    }

    public function test_unpublished_and_unknown_pages_are_404_for_visitors(): void
    {
        $this->page('Draft', published: false);
        $this->page('Live');
        $this->asVisitor();

        $this->get('/p/draft')->assertNotFound();
        $this->get('/p/nope')->assertNotFound();
        $this->get('/p/live')->assertOk();
    }
}
