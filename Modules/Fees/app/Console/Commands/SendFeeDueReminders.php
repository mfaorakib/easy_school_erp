<?php

namespace Modules\Fees\Console\Commands;

use Illuminate\Console\Command;
use Modules\Fees\Services\FeeReminderService;

/**
 * Notifies students and guardians about fees that are overdue or about to fall due.
 *
 * All the decisions (who counts, how many days ahead, how often to repeat, the smallest balance worth a
 * message) live in FeeReminderService and the school's Fees -> Reminders settings; this is only the
 * scheduled entry point. It reuses FeeService's balance math, so a reminder cannot quote a figure the school's
 * own ledger disagrees with.
 *
 * Runs daily (see FeesServiceProvider): the "not again within N days" rule is what keeps it from nagging.
 * `--dry-run` lists who would be contacted without sending or logging anything, which is the safe way to try it
 * on a live school; `--force` ignores the repeat rule for a deliberate re-send.
 */
class SendFeeDueReminders extends Command
{
    protected $signature = 'fees:remind-due
        {--min= : Only remind when the amount due is at least this many BDT (default: the school setting)}
        {--dry-run : List who would be notified without sending anything}
        {--force : Remind even those reminded within the repeat window, and even if reminders are switched off}';

    protected $description = 'Notify students/guardians about overdue or soon-due fees';

    public function handle(FeeReminderService $reminders): int
    {
        if (! $reminders->enabled() && ! $this->option('force')) {
            $this->line('Fee reminders are switched off (Fees → Reminders).');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $min = $this->option('min') !== null && $this->option('min') !== '' ? (float) $this->option('min') : null;

        $result = $reminders->run($dryRun, (bool) $this->option('force'), $min);

        if ($dryRun) {
            foreach ($result['students'] as $c) {
                $this->line(sprintf(
                    '  would notify %-28s due %10s  (%d fee%s%s, %d recipient%s)',
                    $c['student']->full_name,
                    number_format($c['due'], 2),
                    $c['count'],
                    $c['count'] === 1 ? '' : 's',
                    $c['overdue'] ? ', overdue' : '',
                    $c['users']->count(),
                    $c['users']->count() === 1 ? '' : 's',
                ));
            }
        }

        $this->info(sprintf(
            '%s %d student(s); %d skipped as reminded recently, %d with no login to reach.',
            $dryRun ? 'Dry run: would remind' : 'Reminded',
            $result['sent'], $result['recent'], $result['no_account'],
        ));

        return self::SUCCESS;
    }
}
