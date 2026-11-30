<?php

namespace Modules\Builder\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Builder\Models\Slider;
use Modules\Builder\Models\Testimonial;

/**
 * Sliders and testimonials.
 *
 * Found by using the screens: a position past the unsigned-int range and a
 * quote past the TEXT column were 500s, a javascript: slide link was printed
 * into the public home page, an empty slide rendered as a blank coloured panel,
 * a replaced image was never deleted from disk, and there was no way to remove
 * an image once set.
 */
class SliderTestimonialTest extends BuilderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /**
     * A real file on disk (not a fake): the fake upload reports its type from the
     * file name, which would let ".png" vouch for text. A real one is sniffed.
     */
    private function textPretendingToBeAPng(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bld');
        file_put_contents($path, 'this is not a picture');

        return new UploadedFile($path, 'fake.png', 'image/png', null, true);
    }

    private function slide(array $overrides = [])
    {
        return $this->postJson(route('builder.sliders.store'), $overrides + ['title' => 'Welcome', 'position' => 0, 'is_active' => 1]);
    }

    private function testimonial(array $overrides = [])
    {
        return $this->postJson(route('builder.testimonials.store'), $overrides + ['name' => 'Rahima', 'quote' => 'Great school', 'rating' => 5]);
    }

    // ------------------------------------------------------------------ Sliders

    public function test_a_slide_is_created_with_an_image(): void
    {
        $this->post(route('builder.sliders.store'), [
            'title' => 'Admission open', 'subtitle' => 'Class 6', 'link_url' => '/p/admissions', 'link_label' => 'Apply', 'position' => 2,
            'is_active' => 1, 'image' => UploadedFile::fake()->image('slide.png'),
        ])->assertSessionHasNoErrors();

        $slider = Slider::firstOrFail();
        Storage::disk('public')->assertExists($slider->image_path);
        $this->assertSame(2, $slider->position);
    }

    public function test_slider_numbers_and_text_are_bounded(): void
    {
        $this->slide(['position' => 4294967296])->assertStatus(422)->assertJsonValidationErrors('position'); // was a 500
        $this->slide(['position' => 100001])->assertStatus(422);
        $this->slide(['position' => -1])->assertStatus(422);
        $this->slide(['position' => 'abc'])->assertStatus(422);
        $this->slide(['position' => 1.5])->assertStatus(422);
        $this->slide(['title' => str_repeat('t', 201)])->assertStatus(422)->assertJsonValidationErrors('title');
        $this->slide(['subtitle' => str_repeat('s', 256)])->assertStatus(422);
        $this->slide(['link_url' => '/'.str_repeat('u', 255)])->assertStatus(422);
        $this->slide(['link_label' => str_repeat('l', 121)])->assertStatus(422);
        $this->slide(['title' => ['x']])->assertStatus(422);
        $this->assertSame(0, Slider::count());

        $this->slide(['title' => str_repeat('t', 200), 'position' => 100000])->assertRedirect();
        $this->assertSame(1, Slider::count());
    }

    public function test_a_slide_link_must_be_safe(): void
    {
        $this->slide(['link_url' => 'javascript:alert(1)', 'link_label' => 'Go'])->assertStatus(422)->assertJsonValidationErrors('link_url');
        $this->slide(['link_url' => 'data:text/html,x', 'link_label' => 'Go'])->assertStatus(422);
        $this->slide(['link_url' => 'https://example.com/apply', 'link_label' => 'Go'])->assertRedirect();
    }

    public function test_a_slide_link_stored_earlier_is_not_printed(): void
    {
        $page = $this->page('Slides');
        $this->rawBlock($page, 'slider', ['heading' => 'S']);
        Slider::create(['title' => 'Old slide', 'link_url' => 'javascript:alert(1)', 'link_label' => 'Go', 'position' => 0, 'is_active' => true]);
        $this->asVisitor();

        $html = $this->get('/p/slides')->assertOk()->getContent();

        $this->assertStringContainsString('Old slide', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_an_empty_slide_is_refused(): void
    {
        $this->slide(['title' => null])->assertStatus(422)->assertJsonValidationErrors('title');
        $this->slide(['title' => null, 'subtitle' => 'Just words'])->assertRedirect();
        $this->post(route('builder.sliders.store'), ['image' => UploadedFile::fake()->image('only-image.png')])->assertSessionHasNoErrors();
    }

    public function test_only_real_pictures_are_accepted(): void
    {
        $this->post(route('builder.sliders.store'), ['title' => 'a', 'image' => UploadedFile::fake()->create('note.txt', 1, 'text/plain')])->assertSessionHasErrors('image');
        $this->post(route('builder.sliders.store'), ['title' => 'b', 'image' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')])->assertSessionHasErrors('image');
        $this->post(route('builder.sliders.store'), ['title' => 'c', 'image' => $this->textPretendingToBeAPng()])->assertSessionHasErrors('image');
        $this->post(route('builder.sliders.store'), ['title' => 'd', 'image' => UploadedFile::fake()->createWithContent('v.svg', '<svg onload="alert(1)"/>')])->assertSessionHasErrors('image');
        $this->post(route('builder.sliders.store'), ['title' => 'e', 'image' => UploadedFile::fake()->image('big.png')->size(4097)])->assertSessionHasErrors('image');

        $this->assertSame(0, Slider::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_replacing_an_image_removes_the_old_file(): void
    {
        $this->post(route('builder.sliders.store'), ['title' => 'S', 'image' => UploadedFile::fake()->image('one.png')]);
        $slider = Slider::firstOrFail();
        $old = $slider->image_path;

        $this->put(route('builder.sliders.update', $slider), ['title' => 'S', 'image' => UploadedFile::fake()->image('two.png')])->assertSessionHasNoErrors();

        $slider->refresh();
        $this->assertNotSame($old, $slider->image_path);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($slider->image_path);
    }

    public function test_updating_without_a_new_image_keeps_the_current_one(): void
    {
        $this->post(route('builder.sliders.store'), ['title' => 'S', 'image' => UploadedFile::fake()->image('one.png')]);
        $slider = Slider::firstOrFail();
        $path = $slider->image_path;

        $this->put(route('builder.sliders.update', $slider), ['title' => 'Renamed'])->assertSessionHasNoErrors();

        $this->assertSame($path, $slider->fresh()->image_path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_an_image_can_be_removed(): void
    {
        $this->post(route('builder.sliders.store'), ['title' => 'S', 'image' => UploadedFile::fake()->image('one.png')]);
        $slider = Slider::firstOrFail();
        $path = $slider->image_path;

        $this->put(route('builder.sliders.update', $slider), ['title' => 'S', 'remove_image' => 1])->assertSessionHasNoErrors();

        $this->assertNull($slider->fresh()->image_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_removing_the_only_content_of_a_slide_is_refused(): void
    {
        $this->post(route('builder.sliders.store'), ['image' => UploadedFile::fake()->image('one.png')]);
        $slider = Slider::firstOrFail();

        $this->putJson(route('builder.sliders.update', $slider), ['remove_image' => 1])->assertStatus(422)->assertJsonValidationErrors('title');
    }

    public function test_deleting_a_slide_keeps_its_file_because_it_can_be_restored(): void
    {
        $this->post(route('builder.sliders.store'), ['title' => 'S', 'image' => UploadedFile::fake()->image('one.png')]);
        $slider = Slider::firstOrFail();

        $this->delete(route('builder.sliders.destroy', $slider))->assertRedirect();

        $this->assertSoftDeleted($slider);
        Storage::disk('public')->assertExists($slider->image_path);
    }

    public function test_deleting_never_touches_files_outside_the_builder_folder(): void
    {
        Storage::disk('public')->put('other/keep.png', 'x');
        $slider = Slider::create(['title' => 'S', 'image_path' => 'other/keep.png', 'position' => 0, 'is_active' => true]);

        $this->put(route('builder.sliders.update', $slider), ['title' => 'S', 'subtitle' => 'kept so the slide is not empty', 'remove_image' => 1]);

        Storage::disk('public')->assertExists('other/keep.png');
    }

    // ------------------------------------------------------------- Testimonials

    public function test_testimonial_text_and_numbers_are_bounded(): void
    {
        $this->testimonial(['quote' => str_repeat('q', 2001)])->assertStatus(422)->assertJsonValidationErrors('quote'); // was a 500 past the TEXT column
        $this->testimonial(['quote' => str_repeat('আ', 2001)])->assertStatus(422);
        $this->testimonial(['name' => str_repeat('n', 201)])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->testimonial(['designation' => str_repeat('d', 256)])->assertStatus(422);
        $this->testimonial(['organization' => str_repeat('o', 256)])->assertStatus(422);
        $this->testimonial(['position' => 4294967296])->assertStatus(422)->assertJsonValidationErrors('position');
        $this->testimonial(['position' => -1])->assertStatus(422);
        $this->testimonial(['rating' => 0])->assertStatus(422);
        $this->testimonial(['rating' => 6])->assertStatus(422);
        $this->testimonial(['rating' => 'abc'])->assertStatus(422);
        $this->testimonial(['name' => ''])->assertStatus(422);
        $this->testimonial(['quote' => ''])->assertStatus(422);
        $this->assertSame(0, Testimonial::count());

        $this->testimonial(['name' => str_repeat('n', 200), 'quote' => str_repeat('আ', 2000)])->assertRedirect();
        $this->assertSame(1, Testimonial::count());
    }

    public function test_a_testimonial_photo_can_be_replaced_and_removed(): void
    {
        $this->post(route('builder.testimonials.store'), ['name' => 'A', 'quote' => 'Q', 'rating' => 5, 'photo' => UploadedFile::fake()->image('a.png')]);
        $testimonial = Testimonial::firstOrFail();
        $first = $testimonial->photo_path;

        $this->put(route('builder.testimonials.update', $testimonial), ['name' => 'A', 'quote' => 'Q', 'rating' => 5, 'photo' => UploadedFile::fake()->image('b.png')])->assertSessionHasNoErrors();
        $second = $testimonial->fresh()->photo_path;

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->put(route('builder.testimonials.update', $testimonial), ['name' => 'A', 'quote' => 'Q', 'rating' => 5, 'remove_photo' => 1])->assertSessionHasNoErrors();

        $this->assertNull($testimonial->fresh()->photo_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_testimonial_text_is_escaped_on_the_public_page(): void
    {
        $page = $this->page('Praise');
        $this->rawBlock($page, 'testimonials', ['heading' => 'Say']);
        Testimonial::create(['name' => '<script>alert(1)</script>', 'quote' => '<img src=x onerror=alert(2)>', 'rating' => 5, 'position' => 0, 'is_active' => true]);
        $this->asVisitor();

        $html = $this->get('/p/praise')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
    }

    public function test_a_long_unbroken_name_wraps_instead_of_widening_the_page(): void
    {
        $page = $this->page('Wide');
        $this->rawBlock($page, 'testimonials', ['heading' => 'Say']);
        Testimonial::create(['name' => str_repeat('W', 120), 'quote' => 'q', 'rating' => 5, 'position' => 0, 'is_active' => true]);
        $this->asVisitor();

        $this->get('/p/wide')->assertOk()->assertSee('.tcard', false)->assertSee('overflow-wrap:anywhere', false);
    }
}
