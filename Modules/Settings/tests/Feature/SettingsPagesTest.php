<?php

namespace Modules\Settings\Tests\Feature;

use App\Support\School;
use Modules\Builder\Models\SiteSetting;
use Modules\Foundation\Models\Setting;
use Modules\Settings\Models\Holiday;
use Modules\Settings\Models\PaymentMethod;
use Modules\Settings\Services\SettingsService;

/**
 * The Settings screens: every page renders, and the singleton forms refuse the input QA found
 * them accepting (ST-1 SMTP port, LC-1 localization, RC-1 appearance colour, General).
 */
class SettingsPagesTest extends SettingsTestCase
{
    private function value(string $key): mixed
    {
        return app(SettingsService::class)->get($key);
    }

    // ------------------------------------------------------------------ Smoke

    public function test_every_settings_page_renders(): void
    {
        $holiday = Holiday::create(['title' => 'Eid', 'from_date' => '2026-06-01', 'to_date' => '2026-06-03']);
        $method = PaymentMethod::create(['name' => 'Cash', 'driver' => 'manual', 'is_active' => true, 'position' => 1]);
        $stripe = PaymentMethod::create(['name' => 'Card', 'driver' => 'stripe', 'is_active' => false, 'position' => 2, 'config' => ['secret_key' => 'sk_x']]);

        foreach ([
            route('settings.index'),
            route('settings.general'),
            route('settings.localization'),
            route('settings.email'),
            route('settings.sms'),
            route('settings.board'),
            route('settings.appearance'),
            route('settings.licences'),
            route('settings.sidebarManager.edit'),
            route('settings.holidays.index'),
            route('settings.holidays.index', ['trashed' => 1]),
            route('settings.holidays.create'),
            route('settings.holidays.show', $holiday),
            route('settings.holidays.edit', $holiday),
            route('settings.paymentMethods.index'),
            route('settings.paymentMethods.index', ['trashed' => 1]),
            route('settings.paymentMethods.create'),
            route('settings.paymentMethods.show', $method),
            route('settings.paymentMethods.show', $stripe),
            route('settings.paymentMethods.edit', $method),
            route('settings.paymentMethods.edit', $stripe),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_teacher_cannot_open_or_save_settings(): void
    {
        $this->actingAsRole('teacher');

        $this->get(route('settings.general'))->assertForbidden();
        $this->put(route('settings.general.update'), ['school_name' => 'X'])->assertForbidden();
        $this->put(route('settings.email.update'), ['mail_host' => 'smtp.example.com'])->assertForbidden();
    }

    // ---------------------------------------------------------------- General

    public function test_the_school_name_reaches_the_shell_and_the_printed_documents(): void
    {
        // The website row exists (the sidebar creates it on the first page view) and the old name is memoised.
        SiteSetting::current()->update(['site_name' => 'EasySchool']); // the install default
        School::flush();
        $this->assertSame('EasySchool', School::name());

        $this->put(route('settings.general.update'), ['school_name' => 'Rose Valley School'])->assertSessionHasNoErrors();

        $this->assertSame('Rose Valley School', School::name());
        // The sidebar shows the website's name, which follows while the two were the same name.
        $this->assertSame('Rose Valley School', SiteSetting::current()->site_name);
        // ...and the browser tab is titled with it.
        $this->get(route('settings.general'))->assertOk()
            ->assertSee('Rose Valley School')
            ->assertSee('— Rose Valley School</title>', false);
    }

    public function test_a_website_name_the_school_chose_on_purpose_is_left_alone(): void
    {
        SiteSetting::current()->update(['site_name' => 'Rose Valley Online']);

        $this->put(route('settings.general.update'), ['school_name' => 'Rose Valley School'])->assertSessionHasNoErrors();

        $this->assertSame('Rose Valley Online', SiteSetting::current()->site_name);
    }

    public function test_the_currency_boxes_open_filled_and_are_checked(): void
    {
        $this->get(route('settings.general'))->assertOk()
            ->assertSee('value="BDT"', false)
            ->assertSee('value="৳"', false);

        $this->put(route('settings.general.update'), ['school_name' => 'S', 'currency_code' => 'bd'])->assertSessionHasErrors('currency_code');
        $this->put(route('settings.general.update'), ['school_name' => 'S', 'currency_code' => 'B1T'])->assertSessionHasErrors('currency_code');
        $this->put(route('settings.general.update'), ['school_name' => 'S', 'currency_code' => 'usd', 'currency_symbol' => '$'])->assertSessionHasNoErrors();

        $this->assertSame('USD', $this->value('currency_code'));
        $this->get(route('settings.general'))->assertSee('value="USD"', false);
    }

    public function test_general_fields_are_validated(): void
    {
        $this->put(route('settings.general.update'), ['school_name' => ''])->assertSessionHasErrors('school_name');
        $this->put(route('settings.general.update'), ['school_name' => str_repeat('n', 256)])->assertSessionHasErrors('school_name');
        $this->put(route('settings.general.update'), ['school_name' => 'S', 'phone' => 'call me'])->assertSessionHasErrors('phone');
        $this->put(route('settings.general.update'), ['school_name' => 'S', 'email' => 'nope'])->assertSessionHasErrors('email');
        $this->put(route('settings.general.update'), ['school_name' => 'S', 'phone' => '+880 1711-000000'])->assertSessionHasNoErrors();
    }

    // ----------------------------------------------------- LC-1 Localization

    private function localization(array $over = []): array
    {
        return $over + [
            'timezone' => 'Asia/Dhaka',
            'date_format' => 'd M Y',
            'default_language' => 'bn',
            'weekend_days' => ['friday', 'saturday'],
        ];
    }

    public function test_localization_refuses_an_unknown_date_format_or_language(): void
    {
        $this->put(route('settings.localization.update'), $this->localization(['date_format' => 'zzz']))->assertSessionHasErrors('date_format');
        $this->put(route('settings.localization.update'), $this->localization(['default_language' => 'xx']))->assertSessionHasErrors('default_language');
        $this->put(route('settings.localization.update'), $this->localization(['timezone' => 'Mars/Phobos']))->assertSessionHasErrors('timezone');

        $this->assertNull($this->value('date_format'));
        $this->assertNull($this->value('default_language'));
    }

    public function test_localization_needs_between_one_and_six_weekly_days_off(): void
    {
        $this->put(route('settings.localization.update'), $this->localization(['weekend_days' => []]))->assertSessionHasErrors('weekend_days');
        $this->put(route('settings.localization.update'), $this->localization(['weekend_days' => null]))->assertSessionHasErrors('weekend_days');
        $this->put(route('settings.localization.update'), $this->localization([
            'weekend_days' => ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
        ]))->assertSessionHasErrors('weekend_days');
        $this->put(route('settings.localization.update'), $this->localization(['weekend_days' => ['friday', 'funday']]))->assertSessionHasErrors('weekend_days.1');
        $this->put(route('settings.localization.update'), $this->localization(['weekend_days' => ['friday', 'friday']]))->assertSessionHasErrors('weekend_days.0');

        $this->put(route('settings.localization.update'), $this->localization())->assertSessionHasNoErrors();
        $this->assertSame(['friday', 'saturday'], app(SettingsService::class)->getArray('weekend_days'));
        $this->assertSame('bn', $this->value('default_language'));

        // The saved weekend comes back ticked.
        $this->get(route('settings.localization'))->assertOk()
            ->assertSee('value="friday" checked', false);
    }

    // ------------------------------------------------------------ ST-1 Email

    private function email(array $over = []): array
    {
        return $over + [
            'mail_host' => 'smtp.example.com', 'mail_port' => '587', 'mail_username' => 'mailer',
            'mail_encryption' => 'tls', 'mail_from_address' => 'school@example.com', 'mail_from_name' => 'School',
        ];
    }

    public function test_an_smtp_port_outside_1_to_65535_is_refused(): void
    {
        foreach (['99999', '0', '-1', '65536', 'abc', '58.7'] as $port) {
            $this->put(route('settings.email.update'), $this->email(['mail_port' => $port]))->assertSessionHasErrors('mail_port');
        }

        $this->assertNull($this->value('mail_port'));

        $this->put(route('settings.email.update'), $this->email(['mail_port' => '65535']))->assertSessionHasNoErrors();
        $this->put(route('settings.email.update'), $this->email())->assertSessionHasNoErrors();
        $this->assertSame('587', $this->value('mail_port'));
    }

    public function test_email_fields_are_validated(): void
    {
        $this->put(route('settings.email.update'), $this->email(['mail_host' => 'smtp example.com; drop']))->assertSessionHasErrors('mail_host');
        $this->put(route('settings.email.update'), $this->email(['mail_encryption' => 'starttls']))->assertSessionHasErrors('mail_encryption');
        $this->put(route('settings.email.update'), $this->email(['mail_from_address' => 'nope']))->assertSessionHasErrors('mail_from_address');
    }

    public function test_the_smtp_password_is_never_sent_back_and_blank_keeps_it(): void
    {
        $this->put(route('settings.email.update'), $this->email(['mail_password' => 'Sekret-pass-123']))->assertSessionHasNoErrors();
        $this->assertSame('Sekret-pass-123', $this->value('mail_password'));

        $this->get(route('settings.email'))->assertOk()
            ->assertDontSee('Sekret-pass-123')
            ->assertSee('type="password"', false);

        // Saving the rest of the form with the password box empty keeps the saved one.
        $this->put(route('settings.email.update'), $this->email(['mail_from_name' => 'Renamed', 'mail_password' => '']))->assertSessionHasNoErrors();
        $this->assertSame('Sekret-pass-123', $this->value('mail_password'));
        $this->assertSame('Renamed', $this->value('mail_from_name'));

        // ...and only the tick removes it.
        $this->put(route('settings.email.update'), $this->email(['clear_mail_password' => 1]))->assertSessionHasNoErrors();
        $this->assertEmpty($this->value('mail_password'));
    }

    public function test_the_sms_api_key_is_never_sent_back_and_blank_keeps_it(): void
    {
        $this->put(route('settings.sms.update'), ['sms_provider' => 'Twilio', 'sms_api_key' => 'key-ABC-987', 'sms_sender_id' => 'SCHOOL'])->assertSessionHasNoErrors();

        $this->get(route('settings.sms'))->assertOk()->assertDontSee('key-ABC-987')->assertSee('type="password"', false);

        $this->put(route('settings.sms.update'), ['sms_provider' => 'Other', 'sms_api_key' => '', 'sms_sender_id' => 'SCHOOL'])->assertSessionHasNoErrors();
        $this->assertSame('key-ABC-987', $this->value('sms_api_key'));
        $this->assertSame('Other', $this->value('sms_provider'));
    }

    // ------------------------------------------------------ RC-1 Appearance

    public function test_the_appearance_colour_must_be_a_real_hex_colour(): void
    {
        foreach (['red;}', '#fff;}', 'url(x)', '#12', '#12345', '4f46e5', 'expression(1)', "#fff\n}body{display:none"] as $bad) {
            $this->put(route('settings.appearance.update'), ['admin_primary_color' => $bad, 'admin_theme' => 'light'])
                ->assertSessionHasErrors('admin_primary_color');
        }

        $this->assertNull($this->value('admin_primary_color'));

        $this->put(route('settings.appearance.update'), ['admin_primary_color' => '#4F46E5', 'admin_theme' => 'dark'])->assertSessionHasNoErrors();
        $this->put(route('settings.appearance.update'), ['admin_primary_color' => '#abc', 'admin_theme' => 'dark'])->assertSessionHasNoErrors();
        $this->put(route('settings.appearance.update'), ['admin_primary_color' => '#abc', 'admin_theme' => 'neon'])->assertSessionHasErrors('admin_theme');
        $this->assertSame('#abc', $this->value('admin_primary_color'));
    }

    public function test_a_bad_colour_already_saved_does_not_reach_the_form(): void
    {
        Setting::create(['group' => 'appearance', 'key' => 'admin_primary_color', 'type' => 'string', 'value' => 'red;}']);

        $this->get(route('settings.appearance'))->assertOk()->assertDontSee('red;}')->assertSee('value="#4f46e5"', false);
    }

    // ------------------------------------------------------------------ Board

    public function test_the_board_form_saves_and_still_refuses_an_unknown_board(): void
    {
        $this->put(route('settings.board.update'), ['eiin' => '123456', 'board' => 'dhaka', 'school_code' => 'S1'])->assertSessionHasNoErrors();
        $this->assertSame('dhaka', $this->value('board'));
        $this->get(route('settings.board'))->assertOk()->assertSee('value="123456"', false);

        $this->put(route('settings.board.update'), ['eiin' => '123456', 'board' => 'mars'])->assertSessionHasErrors('board');
        $this->put(route('settings.board.update'), ['eiin' => 'abc'])->assertSessionHasErrors('eiin');
        $this->assertSame('dhaka', $this->value('board'));
    }

    // ---------------------------------------------------------------- Licences

    public function test_the_licence_screen_lists_every_sellable_feature(): void
    {
        $this->get(route('settings.licences'))->assertOk()->assertViewHas('rows', fn ($rows) => count($rows) === 2);
    }
}
