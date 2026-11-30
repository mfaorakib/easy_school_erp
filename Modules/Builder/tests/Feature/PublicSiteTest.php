<?php

namespace Modules\Builder\Tests\Feature;

use Illuminate\Support\Facades\RateLimiter;
use Modules\Builder\Models\Message;

/**
 * The public contact / newsletter forms, the inbox, and the public site's
 * response headers.
 *
 * Found by using the forms: a message over the 5000-character limit bounced the
 * visitor back to a blank form with no explanation, the Contact and Newsletter
 * sections echoed each other's results, the sixth submission in a minute was a
 * bare "429 Too Many Requests" page, a subscriber could be added twice by
 * changing the case of their address, and the admin inbox showed only the first
 * 90 characters of a message with no way to open it.
 */
class PublicSiteTest extends BuilderTestCase
{
    private string $slug;

    protected function setUp(): void
    {
        parent::setUp();

        $page = $this->page('Contact us');
        $this->slug = '/p/'.$page->slug;
        $this->rawBlock($page, 'contact', ['heading' => 'Get in touch']);
        $this->rawBlock($page, 'newsletter', ['heading' => 'Stay in touch']);

        RateLimiter::clear('builder-submit:127.0.0.1');
        $this->asVisitor();
    }

    private function sendContact(array $overrides = [])
    {
        return $this->from(url($this->slug))->post(route('builder.contact.submit'), $overrides + [
            'type' => 'contact', 'name' => 'Parent', 'email' => 'parent@mail.test', 'subject' => 'Admission', 'body' => 'When does it open?',
        ]);
    }

    private function subscribe(string $email)
    {
        return $this->from(url($this->slug))->post(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => $email]);
    }

    // ---------------------------------------------------------------- Contact

    public function test_a_valid_message_is_stored_and_confirmed_beside_the_contact_form_only(): void
    {
        $this->sendContact()->assertRedirect(url($this->slug).'#cms-contact');

        $this->assertSame('Admission', Message::firstOrFail()->subject);

        $html = $this->followingRedirects()->from(url($this->slug))->post(route('builder.contact.submit'), [
            'type' => 'contact', 'name' => 'Second', 'email' => 'second@mail.test', 'body' => 'Hello',
        ])->getContent();

        // One confirmation, not one per form on the page.
        $this->assertSame(1, substr_count($html, 'class="form-ok"'));
    }

    public function test_a_failed_message_shows_what_is_wrong_and_keeps_what_was_typed(): void
    {
        $response = $this->followingRedirects()->from(url($this->slug))->post(route('builder.contact.submit'), [
            'type' => 'contact', 'name' => 'Parent বাংলা', 'email' => 'parent@mail.test', 'subject' => 'Admission', 'body' => str_repeat('x', 5001),
        ]);

        $response->assertOk()
            ->assertSee('The body field must not be greater than 5000 characters.')
            ->assertSee('value="Parent বাংলা"', false)
            ->assertSee('value="parent@mail.test"', false);

        $this->assertSame(0, Message::count());
        // The error belongs to the contact form; the newsletter form isn't blamed for it.
        $this->assertSame(1, substr_count($response->getContent(), 'class="form-err"'));
    }

    public function test_a_missing_or_invalid_field_is_reported(): void
    {
        $this->followingRedirects()->from(url($this->slug))->post(route('builder.contact.submit'), ['type' => 'contact', 'name' => '', 'email' => 'nope', 'body' => ''])
            ->assertSee('The name field is required.')
            ->assertSee('The email field must be a valid email address.')
            ->assertSee('The body field is required.');
    }

    public function test_the_form_asks_for_no_more_than_it_will_accept(): void
    {
        $this->get($this->slug)->assertOk()->assertSee('maxlength="5000"', false);
    }

    public function test_limits_are_enforced_server_side(): void
    {
        $this->sendContact(['name' => str_repeat('n', 256)])->assertSessionHasErrorsIn('contact', 'name');
        $this->sendContact(['subject' => str_repeat('s', 256)])->assertSessionHasErrorsIn('contact', 'subject');
        $this->sendContact(['name' => ['x']])->assertSessionHasErrorsIn('contact', 'name');
        $this->sendContact(['name' => str_repeat('n', 255)])->assertSessionHasNoErrors();
    }

    public function test_html_in_a_message_is_stored_as_text_and_shown_escaped_to_the_admin(): void
    {
        $this->sendContact(['name' => '<script>alert(1)</script>', 'body' => '<img src=x onerror=alert(2)> & more'])->assertSessionHasNoErrors();

        $this->actingAsRole('admin');
        $message = Message::firstOrFail();

        $list = $this->get(route('builder.messages.index'))->assertOk()->getContent();
        $detail = $this->get(route('builder.messages.show', $message))->assertOk()->getContent();

        foreach ([$list, $detail] as $html) {
            $this->assertStringNotContainsString('<script>alert(1)', $html);
            $this->assertStringNotContainsString('<img src=x onerror', $html);
            $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
        }
    }

    // -------------------------------------------------------------- Newsletter

    public function test_a_subscription_is_confirmed_beside_the_newsletter_form_only(): void
    {
        $html = $this->followingRedirects()->from(url($this->slug))->post(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => 'a@mail.test'])->getContent();

        $this->assertSame(1, substr_count($html, 'class="form-ok"'));
        $this->assertSame(1, Message::where('type', 'subscribe')->count());
    }

    public function test_a_bad_subscription_email_is_reported_beside_the_newsletter_form(): void
    {
        $this->followingRedirects()->from(url($this->slug))->post(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => 'nope'])
            ->assertSee('The email field must be a valid email address.')
            ->assertSee('value="nope"', false);

        $this->assertSame(0, Message::count());
    }

    public function test_subscribing_twice_is_one_subscriber_whatever_the_case(): void
    {
        $this->subscribe('Reader@Mail.test')->assertSessionHasNoErrors();
        $this->subscribe('reader@mail.test')->assertSessionHasNoErrors();
        $this->subscribe(' READER@MAIL.TEST ')->assertSessionHasNoErrors();

        $this->assertSame(1, Message::where('type', 'subscribe')->count());
        $this->assertSame('reader@mail.test', Message::where('type', 'subscribe')->firstOrFail()->email);
    }

    public function test_the_same_address_may_both_subscribe_and_write_in(): void
    {
        $this->subscribe('both@mail.test');
        $this->sendContact(['email' => 'both@mail.test']);

        $this->assertSame(2, Message::count());
    }

    // ------------------------------------------------------------- Throttling

    public function test_the_sixth_submission_in_a_minute_gets_a_readable_page_not_a_bare_429(): void
    {
        foreach (range(1, 5) as $i) {
            $this->subscribe("n{$i}@mail.test")->assertRedirect();
        }

        $response = $this->from(url($this->slug))->post(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => 'n6@mail.test']);

        // The site's own page (header, footer, a way back), not the framework's error page.
        $response->assertStatus(429)
            ->assertSee('Please wait a moment')
            ->assertSee('Go back')
            ->assertSee('<footer class="site">', false)
            ->assertSee('href="'.url($this->slug).'"', false);
        $this->assertNotEmpty($response->headers->get('Retry-After'));
        $this->assertSame(5, Message::count());
    }

    public function test_the_throttle_answers_json_clients_in_json(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => "j{$i}@mail.test"]);
        }

        $this->postJson(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => 'j6@mail.test'])
            ->assertStatus(429)->assertJsonStructure(['message']);
    }

    public function test_the_way_back_never_points_off_the_site(): void
    {
        foreach (range(1, 5) as $i) {
            $this->subscribe("o{$i}@mail.test");
        }

        $this->from('https://evil.example/x')->post(route('builder.contact.submit'), ['type' => 'subscribe', 'email' => 'o6@mail.test'])
            ->assertStatus(429)->assertDontSee('evil.example');
    }

    // ------------------------------------------------------------------ Inbox

    public function test_a_long_message_can_be_read_in_full(): void
    {
        $body = "First line\n".str_repeat('word ', 200)."\nLAST-LINE-MARKER";
        $message = Message::create(['type' => 'contact', 'name' => 'A', 'email' => 'a@mail.test', 'subject' => 'Long', 'body' => $body]);
        $this->actingAsRole('admin');

        $this->get(route('builder.messages.index'))->assertOk()
            ->assertSee(route('builder.messages.show', $message), false)
            ->assertDontSee('LAST-LINE-MARKER');

        $this->get(route('builder.messages.show', $message))->assertOk()
            ->assertSee('LAST-LINE-MARKER')
            ->assertSee('First line')
            ->assertSee('a@mail.test');

        $this->assertTrue($message->fresh()->is_read);
    }

    public function test_opening_a_missing_message_is_404_and_deleting_works(): void
    {
        $message = Message::create(['type' => 'subscribe', 'email' => 'gone@mail.test']);
        $this->actingAsRole('admin');

        $this->get(route('builder.messages.show', 99999))->assertNotFound();
        $this->delete(route('builder.messages.destroy', $message))->assertRedirect();
        $this->assertSoftDeleted($message);
    }

    public function test_the_inbox_is_closed_to_roles_without_the_permission(): void
    {
        $message = Message::create(['type' => 'subscribe', 'email' => 'x@mail.test']);
        $this->actingAsRole('teacher');

        $this->get(route('builder.messages.index'))->assertForbidden();
        $this->get(route('builder.messages.show', $message))->assertForbidden();
    }

    // ---------------------------------------------------------------- Headers

    public function test_the_public_site_sends_baseline_security_headers(): void
    {
        foreach ([$this->slug, '/'] as $path) {
            $response = $this->get($path);

            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            // Deliberately no CSP: the Custom HTML block is arbitrary markup by design.
            $this->assertNull($response->headers->get('Content-Security-Policy'));
        }

        $this->get(url('/p/does-not-exist'))->assertNotFound();
    }

    public function test_the_headers_also_cover_the_form_post_and_stay_off_the_admin(): void
    {
        $this->sendContact()->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->actingAsRole('admin');
        $this->assertNull($this->get(route('builder.pages.index'))->headers->get('X-Frame-Options'));
    }
}
