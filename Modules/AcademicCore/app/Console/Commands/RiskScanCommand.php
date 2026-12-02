<?php

namespace Modules\AcademicCore\Console\Commands;

use Illuminate\Console\Command;
use Modules\AcademicCore\Services\StudentRiskAlertService;

/**
 * Tells each class teacher which of their students have just become critical on the
 * early-warning flags (low attendance, a long absence streak, big unpaid fees, failing
 * subjects ...). Safe to run as often as you like: a flag already announced is not announced
 * again until it has cleared and come back. `--dry-run` reports without writing or notifying.
 *
 * Scheduled daily (see AcademicCoreServiceProvider).
 */
class RiskScanCommand extends Command
{
    protected $signature = 'students:risk-scan {--dry-run : Report what would be announced without saving or notifying}';

    protected $description = 'Notify class teachers about students who newly became critical on the early-warning flags';

    public function handle(StudentRiskAlertService $alerts): int
    {
        $dry = (bool) $this->option('dry-run');
        $r = $alerts->run($dry);

        $this->info(($dry ? 'Dry run: ' : '')."{$r['critical']} critical flag(s); {$r['opened']} new, {$r['cleared']} cleared.");
        $this->line("  {$r['students']} student(s) to announce -> {$r['teachers']} class teacher(s) ".($dry ? 'would be' : 'notified').", {$r['no_teacher']} student(s) have no class teacher to tell.");

        return self::SUCCESS;
    }
}
