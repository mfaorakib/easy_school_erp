<?php

namespace Modules\Attendance\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\Models\StudentAttendance;
use Modules\HumanResource\Models\Staff;

/**
 * Take & read attendance. The roster is always the LIVE enrolment
 * (student_records where is_promote = 0) for the active academic year, so
 * promoted/left students never appear. Saving a day upserts one row per
 * student, so re-saving edits rather than duplicates.
 */
class AttendanceService
{
    /**
     * Live students of a class/section with their status for a given date.
     *
     * @return Collection<int,array{student:Student, status:?string, note:?string}>
     */
    public function studentRoster(int $classId, int $sectionId, string $date, ?int $subjectId = null): Collection
    {
        $records = StudentRecord::live()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->with('student')
            ->orderBy('roll_no')
            ->get();

        $existing = StudentAttendance::where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('date', $date)
            ->where('subject_id', $subjectId)
            ->get()
            ->keyBy('student_id');

        return $records->map(fn ($r) => [
            'student' => $r->student,
            'roll_no' => $r->roll_no,
            'status' => optional($existing->get($r->student_id))->status?->value,
            'note' => optional($existing->get($r->student_id))->note,
        ])->filter(fn ($row) => $row['student'] !== null)->values();
    }

    /**
     * Save a class/section day. $statuses = [student_id => code].
     *
     * @return int number of rows written
     */
    public function saveStudentAttendance(int $classId, int $sectionId, string $date, array $statuses, array $notes = [], ?int $subjectId = null): int
    {
        $yearId = Context::academicYearId();

        // The roster is posted as student_id => status, so a hand-crafted POST
        // could file a Class 1 student's attendance under Class 5. Keep only
        // the students actually enrolled in the class/section being marked.
        $enrolled = StudentRecord::live()
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->pluck('student_id')
            ->all();

        $statuses = array_intersect_key($statuses, array_flip($enrolled));

        return DB::transaction(function () use ($classId, $sectionId, $date, $statuses, $notes, $subjectId, $yearId) {
            $count = 0;
            foreach ($statuses as $studentId => $code) {
                $row = StudentAttendance::withTrashed()->updateOrCreate(
                    ['student_id' => (int) $studentId, 'date' => $date, 'subject_id' => $subjectId],
                    [
                        'class_id' => $classId,
                        'section_id' => $sectionId,
                        'academic_year_id' => $yearId,
                        'status' => $code,
                        'note' => $notes[$studentId] ?? null,
                    ],
                );
                if ($row->trashed()) {
                    $row->restore();
                }
                $count++;
            }

            return $count;
        });
    }

    /**
     * One student's own attendance history (latest first) plus a simple summary.
     *
     * @return array{rows: Collection, present: int, total: int, percent: float}
     */
    public function historyForStudent(int $studentId): array
    {
        $rows = StudentAttendance::where('student_id', $studentId)
            ->orderByDesc('date')
            ->get();

        // A single grouped-count query rather than filtering the whole
        // history collection in PHP a second time — cheap either way at one
        // student's scale, but this is the same shape used everywhere else
        // in Attendance/Dashboard now, so present/total stay computed the
        // same way (present = P or L, per AttendanceStatus::isPresent()).
        $total = $rows->count();
        $present = $rows->filter(fn ($r) => $r->status?->isPresent())->count();

        return [
            'rows' => $rows,
            'present' => $present,
            'total' => $total,
            'percent' => $total > 0 ? round($present / $total * 100, 1) : 0.0,
        ];
    }

    /** Attendance percentage only (no row list) — used where the detail rows aren't needed, e.g. a report card. */
    public function attendancePercent(int $studentId, ?string $fromDate = null, ?string $toDate = null): float
    {
        $counts = StudentAttendance::where('student_id', $studentId)
            ->when($fromDate, fn ($q) => $q->where('date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->where('date', '<=', $toDate))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get()
            // `status` is cast to the AttendanceStatus enum; pluck()ing it as a
            // key would throw "Illegal offset type" — use the backed value.
            ->mapWithKeys(fn ($r) => [
                ($r->status instanceof AttendanceStatus ? $r->status->value : (string) $r->status) => (int) $r->total,
            ]);

        $total = (int) $counts->sum();
        if ($total === 0) {
            return 0.0;
        }

        // Matches AttendanceStatus::isPresent() — Present, Late, and Half-Day all count as present.
        $present = (int) ($counts['P'] ?? 0) + (int) ($counts['L'] ?? 0) + (int) ($counts['F'] ?? 0);

        return round($present / $total * 100, 1);
    }

    /** Active staff with their status for a date. */
    public function staffRoster(string $date): Collection
    {
        $staff = Staff::where('is_active', true)->with('user.roles')->orderBy('full_name')->get();

        $existing = StaffAttendance::where('date', $date)->get()->keyBy('staff_id');

        return $staff->map(fn ($s) => [
            'staff' => $s,
            'status' => optional($existing->get($s->id))->status?->value,
            'note' => optional($existing->get($s->id))->note,
        ]);
    }

    /**
     * Save staff day. $statuses = [staff_id => code].
     *
     * Only staff who are on the roster (active, not deleted) are written — an id that
     * isn't is skipped, exactly like the student sheet skips a student who is not
     * enrolled in the class. It used to be handed to the database and died as an FK 500.
     *
     * @return int number of rows written
     */
    public function saveStaffAttendance(string $date, array $statuses, array $notes = []): int
    {
        $onRoster = Staff::where('is_active', true)
            ->whereIn('id', array_filter(array_map('intval', array_keys($statuses))))
            ->pluck('id')
            ->all();

        $statuses = array_intersect_key($statuses, array_flip($onRoster));

        return DB::transaction(function () use ($date, $statuses, $notes) {
            $count = 0;
            foreach ($statuses as $staffId => $code) {
                // withTrashed(): the (staff, date) pair is unique even for a removed row, so a day that
                // was once deleted is brought back and rewritten instead of colliding with it.
                $row = StaffAttendance::withTrashed()->updateOrCreate(
                    ['staff_id' => (int) $staffId, 'date' => $date],
                    ['status' => $code, 'note' => $notes[$staffId] ?? null],
                );
                if ($row->trashed()) {
                    $row->restore();
                }
                $count++;
            }

            return $count;
        });
    }
}
