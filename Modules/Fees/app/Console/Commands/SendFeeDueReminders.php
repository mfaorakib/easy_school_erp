<?php

namespace Modules\Fees\Console\Commands;

use App\Notifications\FeeDueReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Services\FeeService;

/**
 * Notifies a student and their guardian of the total fees still outstanding.
 *
 * Reuses FeeService::ledgersFor() — the exact balance math the fee-collect
 * screen and the portal already show — so a reminder can never quote a figure
 * that disagrees with what the school's own ledger says.
 *
 * Scheduled monthly (see FeesServiceProvider). `--dry-run` prints who would be
 * contacted without sending anything, which is the safe way to try it on a live
 * school before letting the schedule loose.
 */
class SendFeeDueReminders extends Command
{
    protected $signature = 'fees:remind-due
        {--min=1 : Only remind when the outstanding total is at least this many BDT}
        {--dry-run : List who would be notified without sending anything}';

    protected $description = 'Notify students/guardians about their outstanding fee balance';

    public function handle(FeeService $fees): int
    {
        $min    = (float) $this->option('min');
        $dryRun = (bool) $this->option('dry-run');

        // Only live students: a left/archived student should never be chased.
        $students = Student::where('is_active', true)
            ->with(['user', 'guardian.user'])
            ->get();

        if ($students->isEmpty()) {
            $this->warn('No active students.');

            return self::SUCCESS;
        }

        // One bulk query for every student's ledger rather than one per student.
        $ledgers = $fees->ledgersFor($students->pluck('id')->all());

        $sent = 0;
        $skipped = 0;

        foreach ($students as $student) {
            $rows = $ledgers[$student->id] ?? [];

            $due = round(collect($rows)->sum(fn ($r) => (float) $r['balance']['due']), 2);
            $unpaidCount = collect($rows)->filter(fn ($r) => (float) $r['balance']['due'] > 0)->count();

            if ($due < $min) {
                $skipped++;

                continue;
            }

            // Reach the student's own login and the guardian's, skipping either
            // if that account does not exist; unique() stops a guardian who is
            // also the student's user from being notified twice.
            $recipients = collect([$student->user, $student->guardian?->user])
                ->filter()
                ->unique('id');

            if ($recipients->isEmpty()) {
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $this->line(sprintf(
                    '  would notify %-28s due %10s  (%d fee%s, %d recipient%s)',
                    $student->full_name,
                    number_format($due, 2),
                    $unpaidCount,
                    $unpaidCount === 1 ? '' : 's',
                    $recipients->count(),
                    $recipients->count() === 1 ? '' : 's',
                ));
            } else {
                Notification::send($recipients, new FeeDueReminder($student->full_name, $due, $unpaidCount));
            }

            $sent++;
        }

        $this->info($dryRun
            ? "Dry run: {$sent} student(s) would be reminded, {$skipped} skipped."
            : "Reminded {$sent} student(s); {$skipped} skipped (nothing owed or no account).");

        return self::SUCCESS;
    }
}
