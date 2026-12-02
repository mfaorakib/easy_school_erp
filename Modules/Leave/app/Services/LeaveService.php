<?php

namespace Modules\Leave\Services;

use App\Notifications\LeaveReviewed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StaffShift;
use Modules\Leave\Models\TeacherEvaluation;

/**
 * Leave, evaluation and shift logic.
 *
 * Leave balance = the type's annual quota − the days already taken on APPROVED
 * applications of that type this year. A pending application does not consume
 * balance until it is approved, but a NEW request is checked against
 * approved + still-pending days, so a person cannot queue up more than the quota.
 */
class LeaveService
{
    /** How far back a leave may start (back-dating a few days is normal; 2020 is a typo). */
    public const MAX_BACKDATE_DAYS = 30;

    /** Inclusive day count between two dates. */
    public function dayCount(string $from, string $to): int
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    /** Create a leave application (pending). */
    public function apply(array $data): LeaveApplication
    {
        $days = $this->guard($data);

        return LeaveApplication::create([
            'staff_id' => $data['staff_id'],
            'leave_type_id' => $data['leave_type_id'],
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'days' => $days,
            'reason' => $data['reason'] ?? null,
            'status' => LeaveApplication::STATUS_PENDING,
        ]);
    }

    /** Change a PENDING application (same checks as applying, ignoring the application itself). */
    public function updateApplication(LeaveApplication $application, array $data): LeaveApplication
    {
        if (! $application->isPending()) {
            throw ValidationException::withMessages(['status' => __('a2.leave_not_pending')]);
        }

        $keepStart = $application->from_date?->toDateString() === Carbon::parse($data['from_date'])->toDateString();
        $days = $this->guard($data + ['staff_id' => $application->staff_id], $application->id, $keepStart);

        $application->update([
            'leave_type_id' => $data['leave_type_id'],
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'days' => $days,
            'reason' => $data['reason'] ?? null,
        ]);

        return $application;
    }

    /**
     * The rules every new / edited application must pass. Returns the day count.
     *
     * @throws ValidationException
     */
    private function guard(array $data, ?int $ignoreId = null, bool $keepStart = false): int
    {
        $type = LeaveType::active()->find($data['leave_type_id']);
        if (! $type) {
            throw ValidationException::withMessages(['leave_type_id' => __('a2.leave_type_unavailable')]);
        }

        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'])->startOfDay();

        if (! $keepStart && $from->lt(now()->startOfDay()->subDays(self::MAX_BACKDATE_DAYS))) {
            throw ValidationException::withMessages(['from_date' => __('a2.leave_too_old', ['days' => self::MAX_BACKDATE_DAYS])]);
        }
        if ($to->gt(now()->addYear())) {
            throw ValidationException::withMessages(['to_date' => __('a2.leave_too_far')]);
        }

        $overlaps = LeaveApplication::where('staff_id', $data['staff_id'])
            ->whereIn('status', [LeaveApplication::STATUS_PENDING, LeaveApplication::STATUS_APPROVED])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('from_date', '<=', $data['to_date'])
            ->where('to_date', '>=', $data['from_date'])
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['from_date' => __('a2.leave_overlap')]);
        }

        $days = $this->dayCount($data['from_date'], $data['to_date']);
        $committed = $this->committedDays((int) $data['staff_id'], $type, $ignoreId);
        $remaining = max(0, (int) $type->days_allowed - $committed);

        if ($days > $remaining) {
            throw ValidationException::withMessages([
                'to_date' => __('a2.leave_over_balance', [
                    'type' => $type->name, 'remaining' => $remaining, 'requested' => $days,
                ]),
            ]);
        }

        return $days;
    }

    /** Approve or reject an application. */
    public function review(LeaveApplication $application, string $status, ?string $note = null): LeaveApplication
    {
        if ($application->status !== LeaveApplication::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => __('a2.leave_already_reviewed', ['status' => __('a2.status_'.$application->status)]),
            ]);
        }

        if ($status === LeaveApplication::STATUS_APPROVED) {
            $remaining = $this->balance($application->staff_id, $application->type);

            if ($application->days > $remaining) {
                throw ValidationException::withMessages([
                    'status' => __('a2.leave_approve_over_balance', [
                        'type' => $application->type->name, 'remaining' => $remaining, 'requested' => $application->days,
                    ]),
                ]);
            }
        }

        $application->update([
            'status' => $status,
            'review_note' => $note,
            'reviewed_by' => Auth::id(),
        ]);

        if ($user = optional($application->staff)->user) {
            $user->notify(new LeaveReviewed($application->fresh('type')));
        }

        return $application;
    }

    /** Days remaining for a staff member on a leave type this year (approved leave only). */
    public function balance(int $staffId, LeaveType $type): int
    {
        $used = (int) LeaveApplication::where('staff_id', $staffId)
            ->where('leave_type_id', $type->id)
            ->where('status', LeaveApplication::STATUS_APPROVED)
            ->sum('days');

        return max(0, (int) $type->days_allowed - $used);
    }

    /** Days already approved OR still waiting for approval on a type — what a new request competes with. */
    private function committedDays(int $staffId, LeaveType $type, ?int $ignoreId = null): int
    {
        return (int) LeaveApplication::where('staff_id', $staffId)
            ->where('leave_type_id', $type->id)
            ->whereIn('status', [LeaveApplication::STATUS_PENDING, LeaveApplication::STATUS_APPROVED])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->sum('days');
    }

    /** @return array<int,array{type:LeaveType, allowed:int, used:int, remaining:int}> */
    public function balanceSheet(int $staffId): array
    {
        return LeaveType::active()->orderBy('name')->get()->map(function ($type) use ($staffId) {
            $used = (int) LeaveApplication::where('staff_id', $staffId)
                ->where('leave_type_id', $type->id)
                ->where('status', LeaveApplication::STATUS_APPROVED)->sum('days');

            return ['type' => $type, 'allowed' => (int) $type->days_allowed, 'used' => $used, 'remaining' => max(0, (int) $type->days_allowed - $used)];
        })->all();
    }

    // -------------------------------------------------------------- Shifts

    /**
     * Give a staff member a shift, or take it away when $shiftId is null ("no shift").
     *
     * staff_shifts is unique per staff member (across sessions), so the row is found
     * even if it is in the trash or belongs to another session and brought up to date,
     * instead of inserting a second one (a duplicate-key 500).
     */
    public function assignShift(int $staffId, ?int $shiftId): ?StaffShift
    {
        return DB::transaction(function () use ($staffId, $shiftId) {
            $row = StaffShift::allYears()->withTrashed()->where('staff_id', $staffId)->first();

            if ($shiftId === null) {
                $row?->delete();

                return null;
            }

            if ($row) {
                if ($row->trashed()) {
                    $row->restore();
                }
                $row->forceFill(['shift_id' => $shiftId, 'academic_year_id' => \App\Core\Support\Context::academicYearId() ?? $row->academic_year_id])->save();

                return $row;
            }

            return StaffShift::create(['staff_id' => $staffId, 'shift_id' => $shiftId]);
        });
    }

    // ---------------------------------------------------------- Evaluation

    /**
     * Normalise submitted criteria and average their scores.
     *
     * @return array{0: list<array{name:string,score:float}>, 1: float}
     */
    public function scoreCriteria(array $criteria): array
    {
        $rows = collect($criteria)
            ->filter(fn ($c) => filled($c['name'] ?? null))
            ->map(fn ($c) => ['name' => trim((string) $c['name']), 'score' => (float) ($c['score'] ?? 0)])
            ->values();

        $total = $rows->isEmpty() ? 0.0 : round($rows->avg('score'), 2);

        return [$rows->all(), $total];
    }

    /**
     * Record a teacher evaluation. `criteria` is a list of ['name'=>, 'score'=>];
     * total_score is the average of the scores.
     */
    public function evaluate(array $data): TeacherEvaluation
    {
        [$criteria, $total] = $this->scoreCriteria($data['criteria'] ?? []);

        return TeacherEvaluation::create([
            'staff_id' => $data['staff_id'],
            'term' => $data['term'] ?? null,
            'evaluation_date' => $data['evaluation_date'] ?? now()->toDateString(),
            'criteria' => $criteria,
            'total_score' => $total,
            'remarks' => $data['remarks'] ?? null,
            'evaluated_by' => Auth::id(),
        ]);
    }
}
