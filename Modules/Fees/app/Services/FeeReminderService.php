<?php

namespace Modules\Fees\Services;

use App\Notifications\FeeDueReminder;
use App\Support\PushReach;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\Student;
use Modules\Foundation\Services\SettingService;

/**
 * Automatic fee reminders: who is owed a nudge today, and sending it.
 *
 * Three school-set rules (Fees -> Reminders), all in the shared settings table:
 *   - switch      : reminders on / off (on, as the monthly one always was)
 *   - before days : also remind this many days BEFORE a fee falls due (default 3)
 *   - repeat days : never remind the same student again within this many days (default 7)
 *   - minimum     : ignore balances smaller than this (default 1) - rounding dust
 *
 * A fee counts when it is overdue, due within the "before" window, or has no due date at all (it is owed from
 * the day it was assigned). What the reminder says is owed is the sum of just those fees - not the fee that is
 * not due for another term - using the same FeeService balance math as the collect screen, so a reminder can
 * never quote a figure the ledger disagrees with.
 *
 * Reach is recorded, not assumed: each reminder logs how many logins it went to and how many of those have a
 * device to push to. A student with neither a student nor a guardian login cannot be reminded and is counted
 * as such rather than silently dropped.
 */
class FeeReminderService
{
    public const ENABLED = 'fees.reminder_enabled';

    public const BEFORE_DAYS = 'fees.reminder_before_days';

    public const REPEAT_DAYS = 'fees.reminder_repeat_days';

    public const MIN_AMOUNT = 'fees.reminder_min_amount';

    public const GROUP = 'fees';

    public function __construct(
        private readonly SettingService $settings,
        private readonly FeeService $fees,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::ENABLED, true);
    }

    public function beforeDays(): int
    {
        return max(0, (int) $this->settings->get(self::BEFORE_DAYS, 3));
    }

    public function repeatDays(): int
    {
        return max(1, (int) $this->settings->get(self::REPEAT_DAYS, 7));
    }

    public function minAmount(): float
    {
        return max(0.01, (float) $this->settings->get(self::MIN_AMOUNT, 1));
    }

    public function save(bool $enabled, int $beforeDays, int $repeatDays, float $minAmount): void
    {
        $this->settings->set(self::ENABLED, $enabled, 'bool', self::GROUP);
        $this->settings->set(self::BEFORE_DAYS, $beforeDays, 'int', self::GROUP);
        $this->settings->set(self::REPEAT_DAYS, $repeatDays, 'int', self::GROUP);
        $this->settings->set(self::MIN_AMOUNT, $minAmount, 'string', self::GROUP);
    }

    /**
     * Everyone who currently owes something that counts, most urgent first. Nothing is sent here.
     *
     * @return Collection<int, array{student: Student, due: float, count: int, overdue: bool, earliest: ?Carbon, users: Collection, last: ?Carbon, cooling: bool}>
     */
    public function candidates(?Carbon $today = null, ?float $minOverride = null): Collection
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $horizon = $today->copy()->addDays($this->beforeDays());
        $min = $minOverride !== null ? max(0.01, $minOverride) : $this->minAmount();
        $coolBefore = now()->subDays($this->repeatDays());

        $students = Student::query()->where('is_active', true)->with(['user', 'guardian.user'])->get();
        $ledgers = $this->fees->ledgersFor($students->pluck('id')->all());

        $last = DB::table('fee_reminder_logs')
            ->whereIn('student_id', $students->pluck('id')->all())
            ->groupBy('student_id')
            ->selectRaw('student_id, MAX(sent_at) as at')
            ->pluck('at', 'student_id');

        return $students->map(function (Student $s) use ($ledgers, $horizon, $today, $min, $last, $coolBefore) {
            $counted = collect($ledgers[$s->id] ?? [])->filter(function ($row) use ($horizon) {
                if ((float) $row['balance']['due'] <= 0) {
                    return false;
                }
                $due = $row['assignment']->master?->due_date;

                return $due === null || $due->lte($horizon);
            });

            $owed = round($counted->sum(fn ($r) => (float) $r['balance']['due']), 2);
            if ($owed < $min) {
                return null;
            }

            $dates = $counted->map(fn ($r) => $r['assignment']->master?->due_date)->filter();
            $lastAt = isset($last[$s->id]) ? Carbon::parse($last[$s->id]) : null;

            return [
                'student' => $s,
                'due' => $owed,
                'count' => $counted->count(),
                'overdue' => $dates->contains(fn ($d) => $d->lt($today)),
                'earliest' => $dates->isEmpty() ? null : $dates->min(),
                'users' => collect([$s->user, $s->guardian?->user])->filter(fn ($u) => $u && $u->is_active)->unique('id')->values(),
                'last' => $lastAt,
                'cooling' => $lastAt !== null && $lastAt->gt($coolBefore),
            ];
        })->filter()->sortBy([['overdue', 'desc'], ['due', 'desc']])->values();
    }

    /**
     * Remind everyone due a reminder today.
     *
     * @param  bool  $dryRun  work out who, send nothing, log nothing
     * @param  bool  $force  ignore the "not again within N days" rule (a deliberate "send now")
     * @return array{sent:int, no_account:int, recent:int, students: Collection}
     */
    public function run(bool $dryRun = false, bool $force = false, ?float $minOverride = null): array
    {
        $sent = $noAccount = $recent = 0;
        $reminded = collect();

        foreach ($this->candidates(null, $minOverride) as $c) {
            if ($c['users']->isEmpty()) {
                $noAccount++;

                continue;
            }
            if ($c['cooling'] && ! $force) {
                $recent++;

                continue;
            }

            if (! $dryRun) {
                Notification::send($c['users'], new FeeDueReminder(
                    $c['student']->full_name, $c['due'], $c['count'], $c['overdue'],
                ));

                DB::table('fee_reminder_logs')->insert([
                    'student_id' => $c['student']->id, 'amount' => $c['due'], 'fee_count' => $c['count'],
                    'overdue' => $c['overdue'], 'recipients' => $c['users']->count(),
                    'push_ready' => PushReach::users($c['users']->pluck('id')->all())->count(),
                    'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $sent++;
            $reminded->push($c);
        }

        return ['sent' => $sent, 'no_account' => $noAccount, 'recent' => $recent, 'students' => $reminded];
    }
}
