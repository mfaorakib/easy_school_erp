<?php

namespace Modules\Communication\Services;

use App\Models\User;
use App\Notifications\SchoolMessage;
use App\Support\PushReach;
use App\Support\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\Student;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Communication\Models\Broadcast;
use Modules\Fees\Services\FeeService;
use Modules\HumanResource\Models\Staff;

/**
 * "Send message": works out WHO a message is for and what each of them reads, then sends it as a push + a
 * bell notification (free - no SMS gateway).
 *
 * A message is built per person, not once: "{student} has ৳{due} outstanding" must name each child and
 * their own figure, and a guardian of two children gets two different messages. The same words are never
 * sent to the same login twice.
 *
 * Reach is reported honestly, before and after sending. Push only goes to people who have a login AND turned
 * notifications on, so the preview says how many that is, and how many students nobody could be reached for
 * at all - the numbers a school needs to know whether this is enough or a paper notice is still needed.
 */
class BroadcastService
{
    public const AUDIENCES = ['guardians', 'class', 'fee_due', 'absent', 'staff'];

    public function __construct(private readonly FeeService $fees) {}

    /** The {placeholders} a message to this audience may use. */
    public static function placeholdersFor(string $audience): array
    {
        return match ($audience) {
            'staff' => ['name', 'school', 'date'],
            'fee_due' => ['name', 'student', 'class', 'due', 'school', 'date'],
            default => ['name', 'student', 'class', 'school', 'date'],
        };
    }

    /**
     * Placeholders used in $text that this audience cannot fill. "{due}" on a message to the whole school would
     * otherwise go out as the literal text "{due}".
     *
     * @return array<int, string>
     */
    public static function unknownPlaceholders(string $audience, string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/i', $text, $m);

        return array_values(array_unique(array_diff($m[1] ?? [], self::placeholdersFor($audience))));
    }

    /**
     * Who it is for and what each person reads.
     *
     * @param  array{class_id?:int|null, section_id?:int|null, min_due?:float|int|null, date?:string|null}  $params
     * @return array{deliveries: Collection<int, array{user: User, student_id: ?int, title: string, body: string}>, targets: int, no_account: int}
     */
    public function plan(string $audience, array $params, string $title, string $body): array
    {
        $targets = $audience === 'staff' ? $this->staffTargets() : $this->studentTargets($audience, $params);
        $date = Carbon::parse($params['date'] ?? now()->toDateString())->format('d M Y');

        $deliveries = collect();
        $noAccount = 0;

        foreach ($targets as $t) {
            if ($t['users']->isEmpty()) {
                $noAccount++;

                continue;
            }

            foreach ($t['users'] as $user) {
                $vars = $t['vars'] + ['name' => $user->name, 'school' => School::name(), 'date' => $date];
                $deliveries->push([
                    'user' => $user,
                    'student_id' => $t['student_id'],
                    'title' => $this->fill($title, $vars),
                    'body' => $this->fill($body, $vars),
                ]);
            }
        }

        // Never the same words to the same login twice (a guardian who is also the student's own user, or who has
        // two children in a message that does not name either).
        $deliveries = $deliveries->unique(fn ($d) => $d['user']->id.'|'.$d['title'].'|'.$d['body'])->values();

        return ['deliveries' => $deliveries, 'targets' => $targets->count(), 'no_account' => $noAccount];
    }

    /**
     * What sending would do, without sending: the numbers and one real example.
     *
     * @return array{targets:int, recipients:int, push:int, no_account:int, sample: ?array{name:string, title:string, body:string}}
     */
    public function preview(string $audience, array $params, string $title, string $body): array
    {
        $plan = $this->plan($audience, $params, $title, $body);
        $first = $plan['deliveries']->first();

        return [
            'targets' => $plan['targets'],
            'recipients' => $plan['deliveries']->pluck('user.id')->unique()->count(),
            'push' => $this->pushReady($plan['deliveries']->pluck('user.id')->unique()->all())->count(),
            'no_account' => $plan['no_account'],
            'sample' => $first ? ['name' => $first['user']->name, 'title' => $first['title'], 'body' => $first['body']] : null,
        ];
    }

    /** Send it, and write the log. Returns the Broadcast row (with its reach counts). */
    public function send(string $audience, array $params, string $title, string $body, ?int $senderId): Broadcast
    {
        $plan = $this->plan($audience, $params, $title, $body);
        $deliveries = $plan['deliveries'];
        $userIds = $deliveries->pluck('user.id')->unique()->all();
        $pushReady = $this->pushReady($userIds)->flip();

        $broadcast = DB::transaction(function () use ($audience, $params, $title, $body, $senderId, $plan, $deliveries, $userIds, $pushReady) {
            $broadcast = Broadcast::create([
                'title' => $title, 'body' => $body, 'audience' => $audience, 'audience_params' => $params ?: null,
                'sent_by' => $senderId,
                'target_count' => $plan['targets'], 'recipient_count' => count($userIds),
                'push_count' => $pushReady->count(), 'no_account_count' => $plan['no_account'],
            ]);

            $now = now();
            foreach ($deliveries->chunk(500) as $chunk) {
                DB::table('broadcast_recipients')->insert($chunk->map(fn ($d) => [
                    'broadcast_id' => $broadcast->id, 'user_id' => $d['user']->id, 'student_id' => $d['student_id'],
                    'title' => mb_substr($d['title'], 0, 120), 'body' => $d['body'],
                    'has_push' => $pushReady->has($d['user']->id), 'created_at' => $now,
                ])->all());
            }

            return $broadcast;
        });

        // Queued per login: the notification is built from the words already filled in for that person.
        foreach ($deliveries->groupBy(fn ($d) => $d['title']."\n".$d['body']) as $group) {
            Notification::send($group->pluck('user')->all(), new SchoolMessage($group->first()['title'], $group->first()['body']));
        }

        return $broadcast;
    }

    /** User ids among $userIds that have at least one device subscribed to push. */
    public function pushReady(array $userIds): Collection
    {
        return PushReach::users($userIds);
    }

    // ---- who ----------------------------------------------------------------------------------

    /** @return Collection<int, array{student_id: ?int, users: Collection<int, User>, vars: array<string,string>}> */
    private function studentTargets(string $audience, array $params): Collection
    {
        $students = Student::query()
            ->where('is_active', true)
            ->with([
                'user', 'guardian.user',
                'records' => fn ($r) => $r->live()->with(['schoolClass:id,name', 'section:id,name']),
            ])
            ->when($audience === 'class', fn ($q) => $q->whereHas('records', fn ($r) => $r->live()
                ->where('class_id', (int) ($params['class_id'] ?? 0))
                ->when(! empty($params['section_id']), fn ($w) => $w->where('section_id', (int) $params['section_id']))))
            ->when($audience === 'absent', fn ($q) => $q->whereIn('id', StudentAttendance::query()
                ->whereDate('date', $params['date'] ?? now()->toDateString())
                ->where('status', 'A')->whereNull('subject_id')->select('student_id')))
            ->orderBy('full_name')
            ->get();

        $dues = [];
        if ($audience === 'fee_due') {
            $min = max(0.01, (float) ($params['min_due'] ?? 1));
            $dues = array_filter($this->fees->totalDueFor($students->pluck('id')->all()), fn ($d) => $d >= $min);
            $students = $students->filter(fn ($s) => isset($dues[$s->id]))->values();
        }

        return $students->map(function (Student $s) use ($dues) {
            $record = $s->records->first();

            return [
                'student_id' => $s->id,
                'users' => collect([$s->user, $s->guardian?->user])->filter(fn ($u) => $u && $u->is_active)->unique('id')->values(),
                'vars' => [
                    'student' => (string) $s->full_name,
                    'class' => $record ? trim(($record->schoolClass->name ?? '').' '.($record->section->name ?? '')) : '',
                    'due' => isset($dues[$s->id]) ? number_format((float) $dues[$s->id], 0) : '',
                ],
            ];
        });
    }

    /** @return Collection<int, array{student_id: ?int, users: Collection<int, User>, vars: array<string,string>}> */
    private function staffTargets(): Collection
    {
        return Staff::query()->where('is_active', true)->with('user')->orderBy('full_name')->get()
            ->map(fn (Staff $s) => [
                'student_id' => null,
                'users' => collect([$s->user])->filter(fn ($u) => $u && $u->is_active)->values(),
                'vars' => [],
            ]);
    }

    /** @param array<string,string> $vars */
    private function fill(string $text, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;
        }

        return strtr($text, $map);
    }
}
