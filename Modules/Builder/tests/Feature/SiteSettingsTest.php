<?php

namespace Modules\Builder\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Builder\Models\SiteSetting;

/**
 * Site settings.
 *
 * Found by using the form: any text was accepted as a colour (and is printed
 * into a <style> block, so `red}*{display:none` blanked the whole public site),
 * javascript: was accepted as a social link, a footer longer than the 255-
 * character column was a 500 although the form allowed 500, and every field of
 * the request - logo_path included - was written to the table.
 */
class SiteSettingsTest extends BuilderTestCase
{
    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'site_name' => 'Green Valley School', 'tagline' => 'Learn well', 'primary_color' => '#112233', 'secondary_color' => '#445566',
            'phone' => '+880 1711-000000', 'email' => 'info@school.test', 'address' => 'Dhaka',
            'facebook' => 'https://facebook.com/school', 'footer_text' => 'Footer',
        ];
    }

    private function save(array $overrides = [])
    {
        return $this->putJson(route('builder.settings.update'), $this->valid($overrides));
    }

    public function test_valid_settings_are_saved_and_shown_on_the_site(): void
    {
        $this->put(route('builder.settings.update'), $this->valid())->assertSessionHasNoErrors();

        $settings = SiteSetting::current();
        $this->assertSame('Green Valley School', $settings->site_name);
        $this->assertSame('#112233', $settings->primary_color);

        $this->page('Home');
        $this->asVisitor();

        $this->get('/p/home')->assertOk()
            ->assertSee('--primary:#112233', false)
            ->assertSee('Green Valley School')
            ->assertSee('https://facebook.com/school', false)
            ->assertSee('tel:+8801711000000', false);
    }

    public function test_a_colour_must_be_a_hex_value(): void
    {
        foreach (['notacolor', 'red', 'red}*{display:none', '#12', '#12345', '#1234567', '#ggg', 'rgb(0,0,0)', '#fff;}', ''] as $bad) {
            $this->save(['primary_color' => $bad])->assertStatus(422)->assertJsonValidationErrors('primary_color');
            $this->save(['secondary_color' => $bad])->assertStatus(422)->assertJsonValidationErrors('secondary_color');
        }

        $this->save(['primary_color' => '#fff', 'secondary_color' => '#AABBCC'])->assertRedirect();
    }

    public function test_a_bad_colour_already_stored_cannot_inject_css(): void
    {
        SiteSetting::current()->update(['primary_color' => 'red}*{display:none', 'secondary_color' => '#12']);
        $this->page('Home');
        $this->asVisitor();

        $html = $this->get('/p/home')->assertOk()->getContent();

        $this->assertStringNotContainsString('display:none;--secondary', $html);
        $this->assertStringNotContainsString('red}*{', $html);
        $this->assertStringContainsString('--primary:#4f46e5', $html);
    }

    public function test_social_links_must_be_web_addresses(): void
    {
        foreach (['facebook', 'twitter', 'youtube', 'linkedin'] as $field) {
            $this->save([$field => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors($field);
            $this->save([$field => 'data:text/html,x'])->assertStatus(422);
            $this->save([$field => 'not a url'])->assertStatus(422);
            $this->save([$field => 'https://example.com/'.str_repeat('a', 250)])->assertStatus(422);
            $this->save([$field => 'https://example.com/ok'])->assertRedirect();
        }
    }

    public function test_a_social_link_stored_earlier_is_not_printed(): void
    {
        SiteSetting::current()->update(['facebook' => 'javascript:alert(1)', 'twitter' => 'https://twitter.com/ok']);
        $this->page('Home');
        $this->asVisitor();

        $html = $this->get('/p/home')->assertOk()->getContent();

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('https://twitter.com/ok', $html);
    }

    public function test_the_footer_limit_matches_the_column(): void
    {
        $this->save(['footer_text' => str_repeat('f', 256)])->assertStatus(422)->assertJsonValidationErrors('footer_text'); // was a 500
        $this->save(['footer_text' => str_repeat('আ', 256)])->assertStatus(422);
        $this->save(['footer_text' => str_repeat('আ', 255)])->assertRedirect();

        $this->assertSame(255, mb_strlen(SiteSetting::current()->footer_text));
    }

    public function test_other_limits_are_validated(): void
    {
        $this->save(['site_name' => ''])->assertStatus(422);
        $this->save(['site_name' => str_repeat('s', 256)])->assertStatus(422);
        $this->save(['site_name' => ['x']])->assertStatus(422);
        $this->save(['tagline' => str_repeat('t', 256)])->assertStatus(422);
        $this->save(['email' => 'not-an-email'])->assertStatus(422);
        $this->save(['phone' => str_repeat('1', 61)])->assertStatus(422);
        $this->save(['address' => str_repeat('a', 256)])->assertStatus(422);
        $this->putJson(route('builder.settings.update'), ['site_name' => 'No colours'])->assertStatus(422);
    }

    public function test_only_the_forms_own_fields_reach_the_table(): void
    {
        $this->put(route('builder.settings.update'), $this->valid([
            'logo_path' => 'https://evil.example/pixel.png', 'favicon_path' => 'x.ico', 'id' => 9, 'created_at' => '2000-01-01 00:00:00',
        ]))->assertSessionHasNoErrors();

        $settings = SiteSetting::current();
        $this->assertNull($settings->logo_path);
        $this->assertNull($settings->favicon_path);
        $this->assertNotSame(9, $settings->id);
        $this->assertNotSame('2000-01-01', $settings->created_at->format('Y-m-d'));
    }

    public function test_the_logo_is_validated_replaced_and_removable(): void
    {
        Storage::fake('public');

        $this->put(route('builder.settings.update'), $this->valid(['logo' => UploadedFile::fake()->create('logo.php', 1, 'application/x-php')]))->assertSessionHasErrors('logo');
        $this->put(route('builder.settings.update'), $this->valid(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"/>')]))->assertSessionHasErrors('logo');
        $this->put(route('builder.settings.update'), $this->valid(['logo' => UploadedFile::fake()->image('logo.png')->size(4097)]))->assertSessionHasErrors('logo');

        $this->put(route('builder.settings.update'), $this->valid(['logo' => UploadedFile::fake()->image('one.png')]))->assertSessionHasNoErrors();
        $first = SiteSetting::current()->logo_path;
        Storage::disk('public')->assertExists($first);

        $this->put(route('builder.settings.update'), $this->valid(['logo' => UploadedFile::fake()->image('two.png')]))->assertSessionHasNoErrors();
        $second = SiteSetting::current()->logo_path;
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        // Saving without touching the logo keeps it...
        $this->put(route('builder.settings.update'), $this->valid())->assertSessionHasNoErrors();
        $this->assertSame($second, SiteSetting::current()->logo_path);

        // ...and it can be taken away.
        $this->put(route('builder.settings.update'), $this->valid(['remove_logo' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(SiteSetting::current()->logo_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_a_favicon_can_be_set_shown_and_removed(): void
    {
        Storage::fake('public');

        $this->put(route('builder.settings.update'), $this->valid(['favicon' => UploadedFile::fake()->create('f.php', 1, 'application/x-php')]))->assertSessionHasErrors('favicon');
        $this->put(route('builder.settings.update'), $this->valid(['favicon' => UploadedFile::fake()->image('big.png')->size(513)]))->assertSessionHasErrors('favicon');

        $this->put(route('builder.settings.update'), $this->valid(['favicon' => UploadedFile::fake()->image('fav.png', 32, 32)]))->assertSessionHasNoErrors();
        $path = SiteSetting::current()->favicon_path;
        Storage::disk('public')->assertExists($path);

        $this->page('Home');
        $this->asVisitor();
        $this->get('/p/home')->assertOk()->assertSee('<link rel="icon" href="', false)->assertSee($path, false);

        $this->actingAsRole('admin');
        $this->put(route('builder.settings.update'), $this->valid(['remove_favicon' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(SiteSetting::current()->favicon_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_page_meta_description_is_used_even_when_the_site_has_no_tagline(): void
    {
        SiteSetting::current()->update(['tagline' => null]);
        $this->page('About')->update(['meta_description' => 'All about our school']);
        $this->page('Plain');
        $this->asVisitor();

        $this->get('/p/about')->assertOk()->assertSee('<meta name="description" content="All about our school">', false);
        $this->get('/p/plain')->assertOk()->assertDontSee('<meta name="description"', false);

        SiteSetting::current()->update(['tagline' => 'Learn well']);
        $this->get('/p/plain')->assertOk()->assertSee('<meta name="description" content="Learn well">', false);
        $this->get('/p/about')->assertOk()->assertSee('content="All about our school"', false);
    }

    public function test_the_settings_form_offers_the_limits_the_rules_enforce(): void
    {
        $this->get(route('builder.settings.edit'))->assertOk()
            ->assertSee('name="footer_text" rows="3"', false)
            ->assertSee('maxlength="255"', false)
            ->assertSee('type="url"', false)
            ->assertSee('name="favicon"', false);
    }
}
