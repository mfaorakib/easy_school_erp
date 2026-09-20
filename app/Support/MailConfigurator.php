<?php

namespace App\Support;

use Modules\Settings\Services\SettingsService;

/**
 * Applies the school's SMTP credentials (Settings > Email) to the runtime mail
 * config — the same job SetTimezone does for the timezone.
 *
 * Without this, Settings > Email was write-only: an admin could fill in host,
 * port, username, password and From address, get "Settings saved.", and every
 * mail the app sent still went wherever MAIL_MAILER happened to point (by
 * default `log`, i.e. storage/logs/laravel.log). Password-reset links and
 * notification mail therefore silently never reached an inbox, with nothing
 * anywhere reporting a failure.
 *
 * Hooked to the MessageSending event rather than web middleware on purpose:
 * every queued notification (all of app/Notifications implement ShouldQueue)
 * is sent by the queue worker, which never runs web middleware — so a
 * middleware-only fix would have left exactly the mail that matters most
 * still going to the log.
 *
 * Only a saved host switches the mailer to SMTP; with the field left blank the
 * .env configuration is untouched, so a deployment that sets MAIL_* in the
 * environment (or deliberately uses `log` in development) keeps working.
 */
class MailConfigurator
{
    public static function apply(): void
    {
        $settings = app(SettingsService::class);

        $host = trim((string) $settings->get('mail_host', ''));

        if ($host !== '') {
            $encryption = (string) $settings->get('mail_encryption', 'tls');

            config([
                'mail.default'                 => 'smtp',
                'mail.mailers.smtp.transport'  => 'smtp',
                'mail.mailers.smtp.host'       => $host,
                'mail.mailers.smtp.port'       => (int) ($settings->get('mail_port') ?: 587),
                'mail.mailers.smtp.username'   => $settings->get('mail_username') ?: null,
                'mail.mailers.smtp.password'   => $settings->get('mail_password') ?: null,
                // "none" is the UI's way of saying no TLS; Laravel expects null.
                'mail.mailers.smtp.encryption' => $encryption === 'none' ? null : $encryption,
            ]);
        }

        // Worth honouring even on the .env mailer, so mail always carries the
        // school's own identity rather than Laravel's default.
        if ($from = $settings->get('mail_from_address')) {
            config(['mail.from.address' => $from]);
        }
        if ($name = $settings->get('mail_from_name')) {
            config(['mail.from.name' => $name]);
        }
    }
}
