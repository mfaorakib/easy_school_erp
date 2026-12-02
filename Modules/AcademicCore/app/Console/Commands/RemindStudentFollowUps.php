<?php

namespace Modules\AcademicCore\Console\Commands;

use Illuminate\Console\Command;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Notifications\StudentFollowUpDue;

/**
 * Tells whoever recorded a parent meeting / counselling note that its follow-up date has arrived.
 *
 * Scheduled daily (see AcademicCoreServiceProvider). Each meeting is announced once:
 * follow_up_notified_at is stamped, and cleared again when the follow-up date is changed. A
 * follow-up that was already marked done is never announced, and neither is one whose recorder
 * has no login any more.
 */
class RemindStudentFollowUps extends Command
{
    protected $signature = 'care:remind-followups {--dry-run : List who would be notified without sending anything}';

    protected $description = 'Notify the recorder of a meeting or counselling note when its follow-up date arrives';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $sent = 0;
        $skipped = 0;

        StudentMeeting::query()
            ->followUpDue()
            ->whereNull('follow_up_notified_at')
            ->with(['student:id,full_name', 'recorder'])
            ->orderBy('id')
            ->chunkById(200, function ($meetings) use ($dry, &$sent, &$skipped) {
                foreach ($meetings as $meeting) {
                    $recorder = $meeting->recorder;

                    if (! $recorder || ! $recorder->is_active) {
                        $skipped++;

                        continue;
                    }

                    if ($dry) {
                        $this->line(sprintf('  would notify %-24s about %s (follow-up %s)', $recorder->name, $meeting->student?->full_name, $meeting->follow_up_on->toDateString()));
                    } else {
                        $recorder->notify(new StudentFollowUpDue(
                            (string) ($meeting->student?->full_name ?? '#'.$meeting->student_id),
                            $meeting->follow_up_on->format('d M Y'),
                            (int) $meeting->student_id,
                            (int) $meeting->id,
                        ));
                        $meeting->forceFill(['follow_up_notified_at' => now()])->saveQuietly();
                    }

                    $sent++;
                }
            });

        $this->info($dry
            ? "Dry run: {$sent} follow-up(s) would be announced, {$skipped} skipped."
            : "Announced {$sent} follow-up(s); {$skipped} skipped (no active recorder).");

        return self::SUCCESS;
    }
}
