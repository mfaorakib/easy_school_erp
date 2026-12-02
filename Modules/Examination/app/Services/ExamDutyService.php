<?php

namespace Modules\Examination\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\TimetableEntry;

/**
 * The exam duty roster: who invigilates which room, and the rule that nobody is in two places at once.
 *
 * A teacher is "busy" for a sitting when they are already on another (not cancelled) duty that overlaps it
 * in time on the same date, or when the weekly timetable has them teaching a period that overlaps it on
 * that weekday. A busy teacher is refused, with the reason, so the board and the log can never double-book.
 */
class ExamDutyService
{
    /**
     * Why this teacher cannot take the slot — empty when they are free.
     *
     * @return list<array{type:string, label:string}>
     */
    public function conflicts(int $teacherId, string $date, string $start, string $end, ?int $exceptId = null): array
    {
        $reasons = [];

        $duties = ExamDuty::query()->activeDuties()->with(['exam', 'classroom'])
            ->where('teacher_id', $teacherId)
            ->whereDate('duty_date', $date)
            ->where('start_time', '<', $end)->where('end_time', '>', $start)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get();

        foreach ($duties as $d) {
            $reasons[] = ['type' => 'duty', 'label' => __('p8.busy_on_duty', [
                'time' => $d->timeLabel(),
                'where' => $d->classroom?->room_no ?: ($d->exam?->name ?? '—'),
            ])];
        }

        foreach ($this->teachingEntries($date, $start, $end, $teacherId) as $entry) {
            $reasons[] = ['type' => 'class', 'label' => $this->teachingLabel($entry)];
        }

        return $reasons;
    }

    /**
     * teacher id => short reason, for everyone busy at that date/time — one pass over the duties and one over the
     * timetable, so the board can flag every teacher in its dropdowns without a query per teacher.
     *
     * @return array<int, string>
     */
    public function busyMap(string $date, string $start, string $end, ?int $exceptId = null): array
    {
        $busy = [];

        $duties = ExamDuty::query()->activeDuties()->with('classroom')
            ->whereDate('duty_date', $date)
            ->where('start_time', '<', $end)->where('end_time', '>', $start)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get();
        foreach ($duties as $d) {
            $busy[$d->teacher_id] ??= __('p8.busy_on_duty', ['time' => $d->timeLabel(), 'where' => $d->classroom?->room_no ?: '—']);
        }

        foreach ($this->teachingEntries($date, $start, $end, null) as $entry) {
            $busy[$entry->teacher_id] ??= $this->teachingLabel($entry);
        }

        return $busy;
    }

    /** Refuse (with the reason) a teacher who is already somewhere else. @throws ValidationException */
    public function assertFree(int $teacherId, string $date, string $start, string $end, ?int $exceptId = null, string $field = 'teacher_id'): void
    {
        $conflicts = $this->conflicts($teacherId, $date, $start, $end, $exceptId);

        if ($conflicts !== []) {
            throw ValidationException::withMessages([
                $field => __('p8.teacher_busy').' '.implode(' ', array_column($conflicts, 'label')),
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): ExamDuty
    {
        return DB::transaction(function () use ($data) {
            $this->assertFree((int) $data['teacher_id'], $this->dateOf($data['duty_date']), $data['start_time'], $data['end_time']);

            return ExamDuty::create($data + ['status' => ExamDuty::STATUS_ASSIGNED, 'recorded_by' => Auth::id()]);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(ExamDuty $duty, array $data): ExamDuty
    {
        return DB::transaction(function () use ($duty, $data) {
            if ($duty->status !== ExamDuty::STATUS_CANCELLED) {
                $this->assertFree(
                    (int) ($data['teacher_id'] ?? $duty->teacher_id),
                    $this->dateOf($data['duty_date'] ?? $duty->duty_date),
                    $data['start_time'] ?? substr((string) $duty->start_time, 0, 5),
                    $data['end_time'] ?? substr((string) $duty->end_time, 0, 5),
                    $duty->id,
                );
            }

            $duty->update($data);

            return $duty;
        });
    }

    /** Record what happened: attended | absent | cancelled | assigned (undo). Attending stamps the time. */
    public function mark(ExamDuty $duty, string $status): ExamDuty
    {
        // Bringing a cancelled or absent duty back to life must not land a teacher on top of another post.
        if (in_array($status, [ExamDuty::STATUS_ASSIGNED, ExamDuty::STATUS_ATTENDED], true) && in_array($duty->status, [ExamDuty::STATUS_CANCELLED, ExamDuty::STATUS_ABSENT], true)) {
            $this->assertFree($duty->teacher_id, $this->dateOf($duty->duty_date), substr((string) $duty->start_time, 0, 5), substr((string) $duty->end_time, 0, 5), $duty->id, 'status');
        }

        $duty->update([
            'status' => $status,
            'attended_at' => $status === ExamDuty::STATUS_ATTENDED ? now() : null,
            'recorded_by' => Auth::id() ?? $duty->recorded_by,
        ]);

        return $duty;
    }

    /** The paper dates of an exam (the days the board offers), earliest first. @return list<string> */
    public function examDates(Exam $exam): array
    {
        return ExamSchedule::where('exam_id', $exam->id)->whereNotNull('exam_date')
            ->distinct()->orderBy('exam_date')->pluck('exam_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->values()->all();
    }

    /** The span the exam papers cover on a date — what a new shift on the board starts out as. @return array{0:?string,1:?string} */
    public function defaultTimes(Exam $exam, string $date): array
    {
        $rows = ExamSchedule::where('exam_id', $exam->id)->whereDate('exam_date', $date)
            ->whereNotNull('start_time')->whereNotNull('end_time')->get(['start_time', 'end_time']);

        if ($rows->isEmpty()) {
            return [null, null];
        }

        return [substr((string) $rows->min('start_time'), 0, 5), substr((string) $rows->max('end_time'), 0, 5)];
    }

    /**
     * The rooms a board offers: those of the exam's seat plan when it has one (that is where the students sit),
     * otherwise every active room.
     *
     * @return Collection<int, Classroom>
     */
    public function roomsFor(Exam $exam): Collection
    {
        $plan = ExamSeatPlan::where('exam_id', $exam->id)->with('rooms.classroom')->first();

        if ($plan && $plan->rooms->isNotEmpty()) {
            return $plan->rooms->pluck('classroom')->filter()->unique('id')->values();
        }

        return Classroom::active()->orderBy('room_no')->get();
    }

    /** Everything a printed roster needs for one exam, grouped by date. @return Collection<string, Collection<int, ExamDuty>> */
    public function rosterFor(Exam $exam): Collection
    {
        return ExamDuty::query()->activeDuties()
            ->where('exam_id', $exam->id)
            ->with(['teacher.designation', 'classroom'])
            ->orderBy('duty_date')->orderBy('start_time')->orderBy('classroom_id')->orderBy('id')
            ->get()
            ->groupBy(fn (ExamDuty $d) => $d->duty_date->toDateString());
    }

    /** @return Collection<int, TimetableEntry> */
    private function teachingEntries(string $date, string $start, string $end, ?int $teacherId): Collection
    {
        $day = strtolower(Carbon::parse($date)->englishDayOfWeek);

        return TimetableEntry::query()
            ->with(['period', 'schoolClass', 'section', 'subject'])
            ->whereNotNull('teacher_id')
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->where('day', $day)
            ->whereHas('period', fn ($q) => $q->where('start_time', '<', $end)->where('end_time', '>', $start))
            ->get();
    }

    private function teachingLabel(TimetableEntry $entry): string
    {
        return __('p8.busy_teaching', [
            'class' => trim(($entry->schoolClass?->name ?? '').' '.($entry->section?->name ?? '')),
            'time' => $entry->period?->timeLabel() ?? '',
        ]);
    }

    private function dateOf(mixed $date): string
    {
        return Carbon::parse($date)->toDateString();
    }
}
