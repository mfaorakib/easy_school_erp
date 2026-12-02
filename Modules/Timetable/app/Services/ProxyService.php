<?php

namespace Modules\Timetable\Services;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Access\Enums\Role;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Notifications\ProxyClassAssigned;

/**
 * Proxy (substitute) classes: who is away on a date, who is free to cover, and the saving,
 * cancelling and reporting around it.
 *
 * "Free" for a period on a date means: not away (approved leave, absent in staff attendance,
 * already being covered, or added by hand as away), no class of their own at that weekday +
 * period, and not already covering something else in that period on that date.
 */
class ProxyService
{
    public const NOTES_MAX = 500;

    /** @var Collection<int, Staff>|null */
    private ?Collection $candidateCache = null;

    public function __construct(private readonly TimetableService $timetable) {}

    // ------------------------------------------------------------------ dates

    /** A strict Y-m-d date, or null (a hand-edited ?date= never reaches a query as-is). */
    public function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) !== 1) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', trim($value));
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === trim($value) ? $date : null;
    }

    /** "monday" — the same spelling TimetableEntry::DAYS uses. */
    public function weekdayOf(Carbon $date): string
    {
        return strtolower($date->englishDayOfWeek);
    }

    /** @return array{0:Carbon,1:Carbon}|null the active academic year's first and last day */
    public function yearBounds(): ?array
    {
        $id = Context::academicYearId();
        $year = $id ? AcademicYear::query()->find($id) : null;

        return $year && $year->start_date && $year->end_date
            ? [$year->start_date->copy()->startOfDay(), $year->end_date->copy()->startOfDay()]
            : null;
    }

    public function insideYear(Carbon $date): bool
    {
        $bounds = $this->yearBounds();

        return $bounds !== null && $date->betweenIncluded($bounds[0], $bounds[1]);
    }

    /** The routine's week (Saturday to Thursday) around any date: day name => that day's date. */
    public function weekDates(Carbon $anyDate): array
    {
        $start = $anyDate->copy()->startOfDay()->startOfWeek(Carbon::SATURDAY);
        $dates = [];
        foreach (TimetableEntry::DAYS as $i => $day) {
            $dates[$day] = $start->copy()->addDays($i);
        }

        return $dates;
    }

    // ------------------------------------------------------------------ who

    /** The staff who can cover a class: active teachers, plus anyone the timetable already gives a class to. */
    public function candidates(): Collection
    {
        if ($this->candidateCache !== null) {
            return $this->candidateCache;
        }

        $scheduled = TimetableEntry::query()->whereNotNull('teacher_id')->distinct()->pluck('teacher_id');

        return $this->candidateCache = Staff::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->role(Role::Teacher->value))
                ->orWhereIn('id', $scheduled))
            ->with('user:id,name')
            ->orderBy('full_name')
            ->get()
            ->keyBy('id');
    }

    /** The staff id of a signed-in user (null for a user with no staff record). */
    public function staffIdFor(?User $user): ?int
    {
        return $user ? Staff::query()->where('user_id', $user->getKey())->value('id') : null;
    }

    /** Admin (can edit the timetable) or the substitute teacher of that very row. */
    public function canMarkTaken(?User $user, ProxyClass $proxy): bool
    {
        if (! $user) {
            return false;
        }

        $staffId = $this->staffIdFor($user);

        return $user->can('timetable.edit') || ($staffId !== null && $staffId === (int) $proxy->substitute_teacher_id);
    }

    /**
     * Staff who are away on a date, with why: approved leave covering it, absent in the staff
     * attendance, the teacher of a class that is already being covered, or added by hand.
     *
     * @param  list<int>  $extraIds  teachers the admin added as away by hand
     * @return array<int, array{source:string, reason:string}> keyed by staff id
     */
    public function awayMap(string $date, array $extraIds = []): array
    {
        $away = [];

        // Later sources never override an earlier (more authoritative) one.
        $add = function (iterable $ids, string $source, string $reason) use (&$away) {
            foreach ($ids as $id) {
                $away[(int) $id] ??= ['source' => $source, 'reason' => $reason];
            }
        };

        $add(LeaveApplication::query()->where('status', LeaveApplication::STATUS_APPROVED)
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)->pluck('staff_id'), 'leave', 'leave');

        $add(StaffAttendance::query()->whereDate('date', $date)->where('status', AttendanceStatus::Absent->value)->pluck('staff_id'), 'absent', 'absent');

        foreach (ProxyClass::query()->live()->whereDate('date', $date)->whereNotNull('absent_teacher_id')->pluck('reason', 'absent_teacher_id') as $id => $reason) {
            $add([$id], 'proxy', in_array($reason, ProxyClass::REASONS, true) ? $reason : 'other');
        }

        $add(array_filter(array_map('intval', $extraIds)), 'manual', 'other');

        return $away;
    }

    // ------------------------------------------------------------------ free / busy

    /**
     * Everything needed to decide who is free on one date, loaded once (a board decides this for
     * dozens of slots).
     *
     * @return array{day:string, regular:array, proxy:array, away:array, regularCount:array, proxyCount:array}
     */
    private function dayContext(string $date, array $extraAway = []): array
    {
        $day = $this->weekdayOf(Carbon::parse($date));

        $regular = [];
        $regularCount = [];
        foreach (TimetableEntry::query()->where('day', $day)->whereNotNull('teacher_id')->get(['id', 'teacher_id', 'class_period_id']) as $e) {
            $regular[(int) $e->class_period_id][(int) $e->teacher_id] = true;
            $regularCount[(int) $e->teacher_id] = ($regularCount[(int) $e->teacher_id] ?? 0) + 1;
        }

        $proxy = [];
        $proxyCount = [];
        foreach (ProxyClass::query()->live()->whereDate('date', $date)->get(['id', 'substitute_teacher_id', 'class_period_id']) as $p) {
            $proxy[(int) $p->class_period_id][(int) $p->substitute_teacher_id] = (int) $p->id;
            $proxyCount[(int) $p->substitute_teacher_id] = ($proxyCount[(int) $p->substitute_teacher_id] ?? 0) + 1;
        }

        return [
            'day' => $day,
            'regular' => $regular,
            'proxy' => $proxy,
            'away' => $this->awayMap($date, $extraAway),
            'regularCount' => $regularCount,
            'proxyCount' => $proxyCount,
        ];
    }

    /** Why a teacher cannot take a period: 'away' | 'regular' | 'proxy', or null when they are free. */
    private function busyReason(array $ctx, int $staffId, int $periodId, ?int $ignoreProxyId = null): ?string
    {
        if (isset($ctx['away'][$staffId])) {
            return 'away';
        }
        if (isset($ctx['regular'][$periodId][$staffId])) {
            return 'regular';
        }
        $proxyId = $ctx['proxy'][$periodId][$staffId] ?? null;

        return ($proxyId !== null && $proxyId !== $ignoreProxyId) ? 'proxy' : null;
    }

    /**
     * Teachers free in one period on one date (for the edit form and API callers).
     *
     * @return Collection<int, Staff> keyed by staff id
     */
    public function freeTeachers(string $date, int $periodId, ?int $ignoreProxyId = null, array $extraAway = []): Collection
    {
        $ctx = $this->dayContext($date, $extraAway);

        return $this->candidates()->filter(fn (Staff $s) => $this->busyReason($ctx, (int) $s->id, $periodId, $ignoreProxyId) === null);
    }

    // ------------------------------------------------------------------ the board

    /**
     * Everything the proxy board shows for a date.
     *
     * @param  list<int>  $extraIds  teachers added as away by hand
     */
    public function board(Carbon $date, array $extraIds = []): array
    {
        $dateStr = $date->toDateString();
        $ctx = $this->dayContext($dateStr, $extraIds);
        $day = $ctx['day'];

        $periods = $this->timetable->periods()->reject(fn ($p) => $p->is_break)->keyBy('id');
        $candidates = $this->candidates();
        $awayIds = array_keys($ctx['away']);

        // Their classes that weekday, one query.
        $entries = TimetableEntry::query()
            ->where('day', $day)->whereIn('teacher_id', $awayIds ?: [0])->whereIn('class_period_id', $periods->keys())
            ->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'classroom:id,room_no'])
            ->get()
            ->sortBy(fn ($e) => [$periods[$e->class_period_id]->position, $periods[$e->class_period_id]->start_time])
            ->groupBy('teacher_id');

        // Proxies already saved for the day, found again by class + section + period.
        $existing = ProxyClass::query()->live()->whereDate('date', $dateStr)->with(ProxyClass::LIST_WITH)->get()
            ->keyBy(fn ($p) => $p->class_id.'-'.$p->section_id.'-'.$p->class_period_id);

        $monthLoad = ProxyClass::query()->live()->between($date->copy()->startOfMonth(), $date->copy()->endOfMonth())
            ->selectRaw('substitute_teacher_id, count(*) as n')->groupBy('substitute_teacher_id')->pluck('n', 'substitute_teacher_id');

        // Name + workload hint for the "who is free" list; the least-used teacher comes first (fair share).
        $labels = [];
        foreach ($candidates as $id => $s) {
            $free = max(0, $periods->count() - ($ctx['regularCount'][$id] ?? 0) - ($ctx['proxyCount'][$id] ?? 0));
            $labels[$id] = $s->displayName().' — '.__('p6.free_hint', ['free' => $free, 'month' => (int) ($monthLoad[$id] ?? 0)]);
        }
        $rank = $candidates->sortBy(fn ($s, $id) => [(int) ($monthLoad[$id] ?? 0), mb_strtolower($s->displayName())])->keys();

        $optionsFor = function (int $periodId, ?int $absentId, ?ProxyClass $own) use ($ctx, $rank, $labels) {
            $options = [];
            foreach ($rank as $id) {
                if ($id !== $absentId && $this->busyReason($ctx, (int) $id, $periodId, $own?->id) === null) {
                    $options[$id] = $labels[$id];
                }
            }
            // The saved substitute must stay selectable even if they have since become busy.
            if ($own && ! isset($options[$own->substitute_teacher_id])) {
                $options[$own->substitute_teacher_id] = $own->substituteTeacher?->displayName() ?? '#'.$own->substitute_teacher_id;
            }

            return $options;
        };

        $groups = [];
        $idle = [];
        $staffById = Staff::withTrashed()->with(['user:id,name', 'designation:id,name'])->whereIn('id', $awayIds ?: [0])->get()->keyBy('id');

        foreach ($ctx['away'] as $staffId => $why) {
            $staff = $staffById->get($staffId);
            $rows = [];
            foreach ($entries->get($staffId, collect()) as $entry) {
                $proxy = $existing->get($entry->class_id.'-'.$entry->section_id.'-'.$entry->class_period_id);
                $rows[] = [
                    'entry' => $entry,
                    'period' => $periods[$entry->class_period_id],
                    'proxy' => $proxy,
                    'options' => $proxy?->isTaken() ? [] : $optionsFor((int) $entry->class_period_id, (int) $staffId, $proxy),
                ];
            }

            if (! $staff) {
                continue;
            }
            // Away staff with no class that weekday (a clerk on leave, a teacher's day off) are only a footnote,
            // unless the admin added them by hand: they asked to see them.
            if ($rows === [] && $why['source'] !== 'manual') {
                if ($candidates->has($staffId)) {
                    $idle[] = $staff->displayName();
                }

                continue;
            }

            $groups[] = ['staff' => $staff, 'source' => $why['source'], 'reason' => $why['reason'], 'rows' => $rows];
        }

        usort($groups, fn ($a, $b) => strcmp(mb_strtolower($a['staff']->displayName()), mb_strtolower($b['staff']->displayName())));

        return [
            'date' => $date,
            'day' => $day,
            'inYear' => $this->insideYear($date),
            'groups' => $groups,
            'idle' => $idle,
            'extraOptions' => $candidates->reject(fn ($s, $id) => isset($ctx['away'][$id]))
                ->mapWithKeys(fn ($s, $id) => [$id => $s->displayName()])->all(),
            'extraIds' => collect($extraIds)->map(fn ($i) => (int) $i)->filter()->unique()->values()->all(),
        ];
    }

    /**
     * Save the whole board at once: every row is checked first and nothing is written if any is wrong.
     *
     * @param  array<int, array{substitute_id?:mixed, reason?:?string, notes?:?string, cancel?:mixed}>  $rows  keyed by timetable entry id
     * @param  list<int>  $extraIds  teachers added as away by hand (they count as away for the free check)
     * @return array{created:int, updated:int, cancelled:int}
     */
    public function saveBoard(Carbon $date, array $rows, array $extraIds, bool $markTaken, ?User $actor, bool $canEdit): array
    {
        $dateStr = $date->toDateString();
        $errors = [];
        $err = function (int $entryId, string $message, string $field = 'substitute_id') use (&$errors) {
            $errors["rows.$entryId.$field"][] = $message;
        };

        $this->assertInsideYear($date);

        $entries = TimetableEntry::query()->whereIn('id', array_keys($rows) ?: [0])->get()->keyBy('id');
        $existing = ProxyClass::query()->live()->whereDate('date', $dateStr)->get()
            ->keyBy(fn ($p) => $p->class_id.'-'.$p->section_id.'-'.$p->class_period_id);
        $ctx = $this->dayContext($dateStr, $extraIds);
        $candidates = $this->candidates();
        $day = $ctx['day'];

        $toCancel = [];
        $toUpdate = [];
        $toCreate = [];

        // Pass 1: cancellations free their teacher up for the rows below.
        foreach ($rows as $entryId => $row) {
            $entry = $entries->get($entryId);
            if (! $entry || ! filter_var($row['cancel'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            $proxy = $existing->get($entry->class_id.'-'.$entry->section_id.'-'.$entry->class_period_id);
            if (! $proxy) {
                continue;
            }
            if (! $canEdit) {
                $err((int) $entryId, __('p6.err_no_edit_permission'));

                continue;
            }
            $toCancel[$proxy->id] = $proxy;
            unset($ctx['proxy'][(int) $proxy->class_period_id][(int) $proxy->substitute_teacher_id]);
            $rows[$entryId]['substitute_id'] = null; // a cancelled row takes no new substitute
        }

        // Pass 2: new and changed rows.
        foreach ($rows as $entryId => $row) {
            $entryId = (int) $entryId;
            $entry = $entries->get($entryId);
            $subId = (int) ($row['substitute_id'] ?? 0);

            if ($subId === 0 && $entry !== null) {
                continue; // nothing chosen: leave the row as it is
            }
            if (! $entry) {
                $err($entryId, __('p6.err_slot_missing'));

                continue;
            }
            if ($entry->day !== $day) {
                $err($entryId, __('p6.err_slot_weekday', ['day' => __('p6.day_'.$day)]));

                continue;
            }

            $key = $entry->class_id.'-'.$entry->section_id.'-'.$entry->class_period_id;
            $proxy = $existing->get($key);
            $absentId = $entry->teacher_id ? (int) $entry->teacher_id : null;
            $reason = $row['reason'] ?? null;
            $reason = in_array($reason, ProxyClass::REASONS, true) ? $reason : ($ctx['away'][$absentId]['reason'] ?? 'other');
            $notes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

            if ($proxy && $proxy->isTaken() && $subId !== (int) $proxy->substitute_teacher_id) {
                $err($entryId, __('p6.err_taken_locked'));

                continue;
            }
            if ($proxy && $proxy->isTaken()) {
                continue; // a taken class is locked on the board
            }
            if ($proxy && $subId === (int) $proxy->substitute_teacher_id && $reason === $proxy->reason && $notes === $proxy->notes) {
                continue; // unchanged
            }
            if ($proxy && ! $canEdit) {
                $err($entryId, __('p6.err_no_edit_permission'));

                continue;
            }

            // Keeping the teacher already saved (only the reason or note changed) needs no new free check.
            if (! ($proxy && $subId === (int) $proxy->substitute_teacher_id)) {
                if ($subId === $absentId) {
                    $err($entryId, __('p6.err_same_teacher'));

                    continue;
                }
                $sub = $candidates->get($subId);
                if (! $sub) {
                    $err($entryId, __('p6.err_substitute_missing'));

                    continue;
                }

                $why = $this->busyReason($ctx, $subId, (int) $entry->class_period_id, $proxy?->id);
                if ($why !== null) {
                    $err($entryId, $this->busyMessage($why, $sub->displayName()));

                    continue;
                }
            }

            // Reserve them so a second row of this same submit cannot book them again in the period.
            if ($proxy) {
                unset($ctx['proxy'][(int) $entry->class_period_id][(int) $proxy->substitute_teacher_id]);
            }
            $ctx['proxy'][(int) $entry->class_period_id][$subId] = -$entryId;

            if ($proxy) {
                $toUpdate[] = [$proxy, ['substitute_teacher_id' => $subId, 'reason' => $reason, 'notes' => $notes]];
            } else {
                $toCreate[] = [
                    'date' => $dateStr,
                    'timetable_entry_id' => $entry->id,
                    'class_id' => $entry->class_id,
                    'section_id' => $entry->section_id,
                    'class_period_id' => $entry->class_period_id,
                    'subject_id' => $entry->subject_id,
                    'absent_teacher_id' => $absentId,
                    'substitute_teacher_id' => $subId,
                    'reason' => $reason,
                    'notes' => $notes,
                    'recorded_by' => $actor?->getKey(),
                ];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $taken = $markTaken && ! $date->isFuture();
        $assigned = collect();

        try {
            DB::transaction(function () use ($toCancel, $toUpdate, $toCreate, $taken, &$assigned) {
                foreach ($toCancel as $proxy) {
                    $proxy->update(['status' => ProxyClass::STATUS_CANCELLED]);
                }
                foreach ($toUpdate as [$proxy, $data]) {
                    $changedSub = (int) $proxy->substitute_teacher_id !== (int) $data['substitute_teacher_id'];
                    $proxy->update($data);
                    if ($changedSub) {
                        $assigned->push($proxy);
                    }
                }
                foreach ($toCreate as $data) {
                    $assigned->push(ProxyClass::create($data + [
                        'status' => $taken ? ProxyClass::STATUS_TAKEN : ProxyClass::STATUS_ASSIGNED,
                        'taken_at' => $taken ? now() : null,
                    ]));
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else saved the same slot a moment ago.
            throw ValidationException::withMessages(['rows' => __('p6.err_duplicate')]);
        }

        $this->notify($assigned);

        return ['created' => count($toCreate), 'updated' => count($toUpdate), 'cancelled' => count($toCancel)];
    }

    // ------------------------------------------------------------------ single records

    /**
     * Change who covers a saved proxy (edit form). The slot and the date stay as they were.
     *
     * @param  array{substitute_teacher_id:int, reason:string, notes:?string}  $data
     */
    public function update(ProxyClass $proxy, array $data): ProxyClass
    {
        if ($proxy->isCancelled()) {
            throw ValidationException::withMessages(['substitute_teacher_id' => __('p6.err_cancelled_locked')]);
        }

        $subId = (int) $data['substitute_teacher_id'];
        $changedSub = $subId !== (int) $proxy->substitute_teacher_id;

        if ($changedSub) {
            $this->assertCanCover($proxy, $subId);
        }

        $proxy->update([
            'substitute_teacher_id' => $subId,
            'reason' => $data['reason'],
            'notes' => $data['notes'] ?? null,
        ]);

        if ($changedSub) {
            $this->notify(collect([$proxy]));
        }

        return $proxy;
    }

    /** Checks a teacher may take this proxy's period on its date; throws a field error otherwise. */
    public function assertCanCover(ProxyClass $proxy, int $substituteId): void
    {
        $field = 'substitute_teacher_id';

        if ($proxy->absent_teacher_id && $substituteId === (int) $proxy->absent_teacher_id) {
            throw ValidationException::withMessages([$field => __('p6.err_same_teacher')]);
        }

        $sub = $this->candidates()->get($substituteId);
        if (! $sub) {
            throw ValidationException::withMessages([$field => __('p6.err_substitute_missing')]);
        }

        $ctx = $this->dayContext($proxy->date->toDateString());
        $why = $this->busyReason($ctx, $substituteId, (int) $proxy->class_period_id, (int) $proxy->id);
        if ($why !== null) {
            throw ValidationException::withMessages([$field => $this->busyMessage($why, $sub->displayName())]);
        }
    }

    public function cancel(ProxyClass $proxy): ProxyClass
    {
        if (! $proxy->isCancelled()) {
            $proxy->update(['status' => ProxyClass::STATUS_CANCELLED]);
        }

        return $proxy;
    }

    /** The substitute took the class. Only an assigned proxy whose day has come can be marked. */
    public function markTaken(ProxyClass $proxy): ProxyClass
    {
        if ($proxy->status !== ProxyClass::STATUS_ASSIGNED) {
            throw ValidationException::withMessages(['status' => __('p6.err_not_assigned')]);
        }
        if ($proxy->date->isFuture()) {
            throw ValidationException::withMessages(['status' => __('p6.err_mark_future')]);
        }

        $proxy->update(['status' => ProxyClass::STATUS_TAKEN, 'taken_at' => now()]);

        return $proxy;
    }

    private function assertInsideYear(Carbon $date): void
    {
        $bounds = $this->yearBounds();

        if ($bounds === null) {
            throw ValidationException::withMessages(['date' => __('p6.err_no_year')]);
        }
        if (! $date->betweenIncluded($bounds[0], $bounds[1])) {
            throw ValidationException::withMessages(['date' => __('p6.err_date_outside_year', [
                'from' => $bounds[0]->format('d M Y'), 'to' => $bounds[1]->format('d M Y'),
            ])]);
        }
    }

    private function busyMessage(string $why, string $name): string
    {
        return match ($why) {
            'away' => __('p6.err_substitute_away', ['name' => $name]),
            'regular' => __('p6.err_substitute_busy', ['name' => $name]),
            default => __('p6.err_substitute_proxy_busy', ['name' => $name]),
        };
    }

    // ------------------------------------------------------------------ notification

    /** One notification per substitute teacher (not per period): "you have 3 proxy classes on 3 Dec". */
    private function notify(Collection $proxies): void
    {
        if ($proxies->isEmpty()) {
            return;
        }

        $proxies = ProxyClass::query()->whereKey($proxies->pluck('id'))
            ->with(ProxyClass::LIST_WITH)->get();

        foreach ($proxies->groupBy(fn ($p) => $p->substitute_teacher_id.'|'.$p->date->toDateString()) as $group) {
            $first = $group->first();
            $user = $first->substituteTeacher?->user;
            if (! $user) {
                continue;
            }

            try {
                $user->notify(new ProxyClassAssigned(
                    $first->date->toDateString(),
                    $group->sortBy(fn ($p) => $p->period?->position)->map(fn ($p) => [
                        'class' => trim(($p->schoolClass?->name ?? '').' '.($p->section?->name ?? '')),
                        'period' => (string) ($p->period?->name ?? ''),
                        'subject' => (string) ($p->subject?->name ?? ''),
                        'absent' => $p->absentTeacher?->displayName(),
                    ])->values()->all(),
                    (int) $first->substitute_teacher_id,
                ));
            } catch (\Throwable $e) {
                // A broken push/queue setup must never undo or block saving the proxy itself.
                report($e);
            }
        }
    }

    // ------------------------------------------------------------------ read API for sibling features

    /**
     * A teacher's proxy numbers (for their profile).
     *
     * `recent` rows carry a `role` attribute: 'given' (they covered) or 'received' (their class was covered).
     *
     * @return array{given:int, taken:int, received:int, recent:Collection, from:?string, to:?string}
     */
    public function summaryFor(int $staffId, $from = null, $to = null, int $limit = 10): array
    {
        $given = ProxyClass::query()->givenBy($staffId)->between($from, $to);

        $recent = ProxyClass::query()->live()
            ->where(fn ($q) => $q->where('substitute_teacher_id', $staffId)->orWhere('absent_teacher_id', $staffId))
            ->between($from, $to)
            ->with([...ProxyClass::LIST_WITH, 'absentTeacher.user:id,name', 'substituteTeacher.user:id,name'])
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->each(fn (ProxyClass $p) => $p->setAttribute('role', (int) $p->substitute_teacher_id === $staffId ? 'given' : 'received'));

        return [
            'given' => (clone $given)->count(),
            'taken' => (clone $given)->where('status', ProxyClass::STATUS_TAKEN)->count(),
            'received' => ProxyClass::query()->receivedBy($staffId)->between($from, $to)->count(),
            'recent' => $recent,
            'from' => $from ? Carbon::parse($from)->toDateString() : null,
            'to' => $to ? Carbon::parse($to)->toDateString() : null,
        ];
    }

    // ------------------------------------------------------------------ report

    /**
     * Per teacher: classes covered (given), of which taken, and their own classes covered by others
     * (received), with a per-class split and a fairness hint.
     *
     * @return array{rows:Collection, totals:array, hint:array}
     */
    public function report(?Carbon $from, ?Carbon $to, bool $onlyActive = true): array
    {
        $proxies = ProxyClass::query()->live()->between($from, $to)
            ->get(['id', 'class_id', 'section_id', 'absent_teacher_id', 'substitute_teacher_id', 'status']);

        $classes = SchoolClass::withTrashed()->whereIn('id', $proxies->pluck('class_id')->unique())->pluck('name', 'id');
        $sections = Section::withTrashed()->whereIn('id', $proxies->pluck('section_id')->unique())->pluck('name', 'id');
        $label = fn ($p) => trim(($classes[$p->class_id] ?? '?').' '.($sections[$p->section_id] ?? ''));

        $stats = [];
        $bump = function (int $staffId, string $field, ProxyClass $p) use (&$stats, $label) {
            $stats[$staffId] ??= ['given' => 0, 'taken' => 0, 'received' => 0, 'classes' => []];
            $stats[$staffId][$field]++;
            $c = $label($p);
            $stats[$staffId]['classes'][$c] ??= ['given' => 0, 'received' => 0];
            $stats[$staffId]['classes'][$c][$field]++;
        };

        foreach ($proxies as $p) {
            $bump((int) $p->substitute_teacher_id, 'given', $p);
            if ($p->isTaken()) {
                $stats[(int) $p->substitute_teacher_id]['taken']++;
            }
            if ($p->absent_teacher_id) {
                $bump((int) $p->absent_teacher_id, 'received', $p);
            }
        }

        $candidates = $this->candidates();
        $ids = array_unique([...array_keys($stats), ...$candidates->keys()->all()]);
        $staff = Staff::withTrashed()->with('user:id,name')->whereIn('id', $ids ?: [0])->get()->keyBy('id');

        $totalGiven = $proxies->count();
        $rows = collect($ids)->map(function ($id) use ($stats, $staff, $totalGiven) {
            $s = $stats[$id] ?? ['given' => 0, 'taken' => 0, 'received' => 0, 'classes' => []];
            ksort($s['classes']);

            return $s + [
                'staff' => $staff->get($id),
                'net' => $s['given'] - $s['received'],
                'share' => $totalGiven > 0 ? round($s['given'] / $totalGiven * 100, 1) : 0.0,
            ];
        })->filter(fn ($r) => $r['staff'] !== null);

        $everyone = $rows;
        $rows = ($onlyActive ? $rows->filter(fn ($r) => $r['given'] > 0 || $r['received'] > 0) : $rows)
            ->sortBy(fn ($r) => [-$r['given'], -$r['received'], mb_strtolower($r['staff']->displayName())])
            ->values();

        $teachers = max(1, $candidates->count() ?: $everyone->count());
        $top = $everyone->sortByDesc('given')->first();
        $idle = $candidates->filter(fn ($s, $id) => ($stats[$id]['given'] ?? 0) === 0);
        $average = round($totalGiven / $teachers, 1);

        return [
            'rows' => $rows,
            'totals' => [
                'given' => $totalGiven,
                'taken' => $proxies->where('status', ProxyClass::STATUS_TAKEN)->count(),
                'received' => $proxies->whereNotNull('absent_teacher_id')->count(),
            ],
            'hint' => [
                'top' => ($top && $top['given'] > 0) ? $top : null,
                'average' => $average,
                'ratio' => ($top && $top['given'] > 0 && $average > 0) ? round($top['given'] / $average, 1) : null,
                'never' => $idle->count(),
                'never_names' => $idle->take(8)->map(fn ($s) => $s->displayName())->values()->all(),
            ],
        ];
    }

    // ------------------------------------------------------------------ effective routine

    /**
     * A teacher's weekly grid for the week of `$date`: slots covered by someone else are marked,
     * and the extra periods they took for others are added.
     *
     * @param  array{periods:Collection, days:array, entries:Collection}  $grid  from TimetableService::teacherGrid()
     */
    public function overlayTeacherWeek(array $grid, int $teacherId, Carbon $date): array
    {
        $dates = $this->weekDates($date);
        $covered = [];
        $extra = [];

        $proxies = ProxyClass::query()->live()
            ->between(reset($dates), end($dates))
            ->where(fn ($q) => $q->where('absent_teacher_id', $teacherId)->orWhere('substitute_teacher_id', $teacherId))
            ->with([...ProxyClass::LIST_WITH, 'absentTeacher.user:id,name', 'substituteTeacher.user:id,name'])
            ->get();

        foreach ($proxies as $p) {
            $key = $p->class_period_id.'|'.$this->weekdayOf($p->date);
            if ((int) $p->absent_teacher_id === $teacherId && (int) $p->substitute_teacher_id !== $teacherId) {
                $covered[$key] = $p;
            }
            if ((int) $p->substitute_teacher_id === $teacherId) {
                $extra[$key][] = $p;
            }
        }

        return $grid + ['date' => $date, 'dates' => $dates, 'covered' => $covered, 'extra' => $extra];
    }

    /**
     * A class/section's weekly grid for the week of `$date`: slots taken by a substitute.
     *
     * @param  array{periods:Collection, days:array, entries:Collection}  $grid  from TimetableService::classGrid()
     */
    public function overlayClassWeek(array $grid, int $classId, int $sectionId, Carbon $date): array
    {
        $dates = $this->weekDates($date);
        $covered = [];

        $proxies = ProxyClass::query()->live()
            ->between(reset($dates), end($dates))
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with([...ProxyClass::LIST_WITH, 'absentTeacher.user:id,name', 'substituteTeacher.user:id,name'])
            ->get();

        foreach ($proxies as $p) {
            $covered[$p->class_period_id.'|'.$this->weekdayOf($p->date)] = $p;
        }

        return $grid + ['date' => $date, 'dates' => $dates, 'covered' => $covered];
    }
}
