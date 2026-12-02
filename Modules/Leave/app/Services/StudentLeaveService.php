<?php

namespace Modules\Leave\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;

/**
 * Student leave/absence requests — parallel to LeaveService but for students, not staff.
 *
 * Every rule lives here (not in a controller) because requests come from more than one
 * place: the guardian/student portal, and the admin screens. A failed rule is thrown as a
 * ValidationException, which Laravel turns into "back with the field errors" on its own.
 */
class StudentLeaveService
{
    /** A student's absence may be reported this many days after it started — no further. */
    public const MAX_BACKDATE_DAYS = 14;

    /** …and one request may cover at most this many days (a longer absence is several requests, or a transfer). */
    public const MAX_SPAN_DAYS = 30;

    /** Inclusive day count between two dates. */
    public function dayCount(string $from, string $to): int
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    /** Create a student leave application (pending). */
    public function apply(array $data): StudentLeaveApplication
    {
        $days = $this->guard($data);

        return StudentLeaveApplication::create([
            'student_id' => $data['student_id'],
            'leave_type_id' => $data['leave_type_id'],
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'days' => $days,
            'reason' => trim((string) $data['reason']),
            'status' => StudentLeaveApplication::STATUS_PENDING,
        ]);
    }

    /** Correct a PENDING request (an admin fixing a date or type) — same rules as applying. */
    public function updateApplication(StudentLeaveApplication $application, array $data): StudentLeaveApplication
    {
        if (! $application->isPending()) {
            throw ValidationException::withMessages(['status' => __('a2.leave_not_pending')]);
        }

        // Leaving the start date as filed must not trip the "too far back" rule on an old request.
        $keepStart = $application->from_date?->toDateString() === Carbon::parse($data['from_date'])->toDateString();
        $days = $this->guard($data + ['student_id' => $application->student_id], $application->id, $keepStart);

        $application->update([
            'leave_type_id' => $data['leave_type_id'],
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'days' => $days,
            'reason' => trim((string) $data['reason']),
        ]);

        return $application;
    }

    /**
     * @throws ValidationException
     */
    private function guard(array $data, ?int $ignoreId = null, bool $keepStart = false): int
    {
        if (! filled(trim((string) ($data['reason'] ?? '')))) {
            throw ValidationException::withMessages(['reason' => __('a2.student_leave_reason_required')]);
        }

        $type = LeaveType::forStudents()->find($data['leave_type_id'] ?? null);
        if (! $type) {
            throw ValidationException::withMessages(['leave_type_id' => __('a2.student_leave_type_unavailable')]);
        }

        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'])->startOfDay();

        if ($to->lt($from)) {
            throw ValidationException::withMessages(['to_date' => __('a2.leave_to_before_from')]);
        }
        if (! $keepStart && $from->lt(now()->startOfDay()->subDays(self::MAX_BACKDATE_DAYS))) {
            throw ValidationException::withMessages(['from_date' => __('a2.leave_too_old', ['days' => self::MAX_BACKDATE_DAYS])]);
        }
        if ($from->gt(now()->addMonths(6))) {
            throw ValidationException::withMessages(['from_date' => __('a2.leave_too_far')]);
        }

        $days = $this->dayCount($data['from_date'], $data['to_date']);
        if ($days > self::MAX_SPAN_DAYS) {
            throw ValidationException::withMessages(['to_date' => __('a2.student_leave_too_long', ['days' => self::MAX_SPAN_DAYS])]);
        }

        if ($this->overlaps((int) $data['student_id'], $data['from_date'], $data['to_date'], $ignoreId)) {
            throw ValidationException::withMessages(['from_date' => __('a2.student_leave_overlap')]);
        }

        return $days;
    }

    /** Does this student already have a pending or approved request touching these dates? */
    public function overlaps(int $studentId, string $from, string $to, ?int $ignoreId = null): bool
    {
        return StudentLeaveApplication::where('student_id', $studentId)
            ->whereIn('status', [StudentLeaveApplication::STATUS_PENDING, StudentLeaveApplication::STATUS_APPROVED])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('from_date', '<=', $to)
            ->where('to_date', '>=', $from)
            ->exists();
    }

    /** Approve or reject an application. */
    public function review(StudentLeaveApplication $application, string $status, ?int $reviewerId, ?string $note = null): StudentLeaveApplication
    {
        if (! $application->isPending()) {
            throw ValidationException::withMessages([
                'status' => __('a2.leave_already_reviewed', ['status' => __('a2.status_'.$application->status)]),
            ]);
        }

        // Two overlapping requests can both be sitting in the queue (filed before the
        // rule existed); approving the second would double-book the same days.
        if ($status === StudentLeaveApplication::STATUS_APPROVED
            && StudentLeaveApplication::where('student_id', $application->student_id)
                ->where('status', StudentLeaveApplication::STATUS_APPROVED)
                ->whereKeyNot($application->id)
                ->where('from_date', '<=', $application->to_date)
                ->where('to_date', '>=', $application->from_date)
                ->exists()) {
            throw ValidationException::withMessages(['status' => __('a2.student_leave_overlap')]);
        }

        $application->update([
            'status' => $status,
            'review_note' => $note,
            'reviewed_by' => $reviewerId,
        ]);

        return $application;
    }

    /** This student's own requests, newest first. */
    public function forStudent(int $studentId): Collection
    {
        return StudentLeaveApplication::where('student_id', $studentId)
            ->with('type')
            ->latest('id')
            ->get();
    }

    /** All requests awaiting admin action, across every student. */
    public function pending(): Collection
    {
        return StudentLeaveApplication::status(StudentLeaveApplication::STATUS_PENDING)
            ->with(['student', 'type'])
            ->latest('id')
            ->get();
    }

    /** Every request (any status), for the admin history view. */
    public function all(): Collection
    {
        return StudentLeaveApplication::with(['student', 'type'])->latest('id')->get();
    }
}
