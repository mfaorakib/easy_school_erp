<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reports whether notifications can actually be delivered.
 *
 * Every piece can be configured correctly and nothing still arrives: the app
 * had VAPID keys, a service worker and three notifications wired to WebPush
 * while the subscriptions table sat empty, so every push was sent to nobody
 * and no error was raised anywhere. A queue worker that is not running fails
 * the same silent way -- the jobs simply queue up.
 *
 * This prints the handful of facts that decide delivery, so the answer to
 * "why did the reminder not arrive?" takes one command instead of a hunt.
 */
class NotificationsHealth extends Command
{
    protected $signature = 'notifications:health';

    protected $description = 'Check whether notifications can actually be delivered';

    public function handle(): int
    {
        $problems = 0;

        $this->newLine();
        $this->line('  <fg=gray>Notification delivery</>');
        $this->newLine();

        // --- Web push -------------------------------------------------------
        $public  = (string) config('webpush.vapid.public_key');
        $private = (string) config('webpush.vapid.private_key');
        $keysOk  = $public !== '' && $private !== '';

        $problems += $this->row('VAPID keys', $keysOk, $keysOk ? 'set' : 'missing — web push cannot be sent');

        $subs = $this->countOrNull('push_subscriptions');
        if ($subs === null) {
            $problems += $this->row('Push subscriptions', false, 'table missing — run migrate');
        } else {
            // Not an error: a new school legitimately has none yet. It is the
            // reason pushes go nowhere, so it is still worth saying plainly.
            $problems += $this->row('Push subscriptions', $subs > 0, $subs > 0
                ? $subs.' device(s) subscribed'
                : 'nobody has opted in yet — no push can reach anyone');
        }

        // --- Queue ----------------------------------------------------------
        // Notifications here implement ShouldQueue, so without a worker they
        // are only ever written to the jobs table.
        $connection = (string) config('queue.default');
        $queued     = $connection === 'database' ? $this->countOrNull('jobs') : null;
        $failed     = $this->countOrNull('failed_jobs');

        $this->row('Queue connection', true, $connection);

        if ($queued !== null) {
            // A backlog is the visible symptom of a worker that is not running.
            $problems += $this->row('Pending jobs', $queued < 25, $queued === 0
                ? 'none waiting'
                : $queued.' waiting — is `php artisan queue:work` running?');
        }

        if ($failed !== null) {
            $problems += $this->row('Failed jobs', $failed === 0, $failed === 0
                ? 'none'
                : $failed.' failed — see `php artisan queue:failed`');
        }

        // --- Mail -----------------------------------------------------------
        $mailer = (string) config('mail.default');
        $host   = (string) config('mail.mailers.smtp.host');
        $mailOk = $mailer !== 'smtp' || $host !== '';

        $problems += $this->row('Mail', $mailOk, $mailer === 'smtp'
            ? ($host !== '' ? 'smtp via '.$host : 'smtp with no host configured')
            : $mailer);

        $this->newLine();

        if ($problems > 0) {
            $this->warn("  {$problems} thing(s) would stop a notification arriving.");
            $this->newLine();

            return self::FAILURE;
        }

        $this->info('  Notifications can be delivered.');
        $this->newLine();

        return self::SUCCESS;
    }

    /** Prints one check and returns 1 when it needs attention, 0 otherwise. */
    private function row(string $label, bool $ok, string $detail): int
    {
        $mark = $ok ? '<fg=green>OK  </>' : '<fg=yellow>WARN</>';
        $this->line(sprintf('  %s  %-22s %s', $mark, $label, $detail));

        return $ok ? 0 : 1;
    }

    /** Row count, or null when the table does not exist (a fresh checkout). */
    private function countOrNull(string $table): ?int
    {
        try {
            return DB::table($table)->count();
        } catch (\Throwable) {
            return null;
        }
    }
}
