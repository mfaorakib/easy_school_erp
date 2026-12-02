<?php

namespace Modules\Reports\Services;

use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Examination\Models\ExamResult;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\Wallet\Models\WalletTransaction;

/**
 * Read-only cross-module reporting. The Reports module owns NO tables — every
 * method here queries other modules' data and returns plain shaped rows the
 * controllers render. All reads are academic-year scoped via the source models'
 * global scopes. Roster-style reports (who is here now, who owes money now) use
 * the live roster — student_records where is_promote = 0. Historical reports
 * over a date range deliberately do not, so a student promoted since the period
 * still appears in the record of it.
 */
class ReportService
{
    public function __construct(private FeeService $fees) {}

    // ---------------------------------------------------------------- People

    /**
     * Live students, optionally filtered by class/section.
     *
     * @return Collection<int,array{record:StudentRecord, student:Student}>
     */
    public function studentList(?int $classId = null, ?int $sectionId = null): Collection
    {
        return StudentRecord::live()
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with(['student.guardian', 'schoolClass', 'section'])
            ->orderBy('class_id')->orderBy('section_id')->orderBy('roll_no')
            ->get()
            ->filter(fn ($r) => $r->student !== null)
            ->map(fn ($r) => ['record' => $r, 'student' => $r->student])
            ->values();
    }

    /**
     * Guardian / contact directory for the live roster (one row per student,
     * showing the linked guardian's contacts).
     *
     * @return Collection<int,array{record:StudentRecord, student:mixed, guardian:mixed}>
     */
    public function guardianList(?int $classId = null, ?int $sectionId = null): Collection
    {
        return $this->studentList($classId, $sectionId)
            ->map(fn ($row) => [
                'record' => $row['record'],
                'student' => $row['student'],
                'guardian' => $row['student']->guardian,
            ]);
    }

    // ------------------------------------------------------------ Attendance

    /**
     * Per-student attendance tallies for a class/section over a date range.
     * Counts each status code (P/L/A/F/H) and a present-rate %.
     *
     * @return array{rows: array<int,array<string,mixed>>, from:string, to:string}
     */
    public function attendanceSummary(int $classId, int $sectionId, string $from, string $to): array
    {
        // NOT live(): this is a historical report over a date range, so it must
        // still list a student who has since been promoted out of the class.
        // live() means is_promote = false, so after a promotion run the report
        // silently dropped almost the whole class — their attendance was
        // recorded and real, but a school could no longer produce last term's
        // register for anyone who moved up. The class/section pair already
        // identifies the right enrolment row.
        $records = StudentRecord::query()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')->orderBy('roll_no')->get()
            ->filter(fn ($r) => $r->student !== null);

        $studentIds = $records->pluck('student_id')->all();

        // One grouped SQL count per (student, status) instead of loading
        // every attendance row in the range and tallying in PHP — status is
        // stored as a plain string column, so COUNT(*)+GROUP BY replaces the
        // enum-cast row-by-row filter() calls exactly.
        $tallies = StudentAttendance::query()
            ->whereIn('student_id', $studentIds)
            ->whereBetween('date', [$from, $to])
            ->selectRaw('student_id, status, COUNT(*) as total')
            ->groupBy('student_id', 'status')
            ->get()
            ->groupBy('student_id');

        $rows = $records->map(function ($r) use ($tallies) {
            $counts = $tallies->get($r->student_id) ?? collect();
            $count = fn (string $code) => (int) ($counts->firstWhere('status', $code)->total ?? 0);

            $p = $count('P');
            $l = $count('L');
            $a = $count('A');
            $f = $count('F');
            $h = $count('H');
            $marked = $p + $l + $a + $f; // holidays excluded from the rate denominator
            $rate = $marked > 0 ? round(($p + $l + $f * 0.5) / $marked * 100, 1) : 0.0;

            return [
                'roll_no' => $r->roll_no,
                'student' => $r->student,
                'present' => $p, 'late' => $l, 'absent' => $a,
                'half' => $f, 'holiday' => $h, 'total' => $marked, 'rate' => $rate,
            ];
        })->values()->all();

        return ['rows' => $rows, 'from' => $from, 'to' => $to];
    }

    // ------------------------------------------------------------------ Fees

    /**
     * Fee payments collected in a date range (optionally a class), with totals.
     *
     * @return array{payments:Collection, total_amount:float, total_fine:float, total_discount:float}
     */
    public function feesCollection(string $from, string $to, ?int $classId = null): array
    {
        $payments = $this->feesCollectionQuery($from, $to, $classId)->get();

        return [
            'payments' => $payments,
            'total_amount' => (float) $payments->sum('amount'),
            'total_fine' => (float) $payments->sum('fine'),
            'total_discount' => (float) $payments->sum('discount'),
        ];
    }

    /** The same payments as a query, so the screen can page them while its totals still cover the whole range. */
    public function feesCollectionQuery(string $from, string $to, ?int $classId = null): \Illuminate\Database\Eloquent\Builder
    {
        return FeePayment::query()
            ->whereBetween('paid_on', [$from, $to])
            ->with(['assignment.student', 'assignment.master.type', 'receiver'])
            ->when($classId, fn ($q) => $q->whereHas('assignment.master', fn ($m) => $m->where('class_id', $classId)))
            ->orderBy('paid_on')->orderBy('id');
    }

    /**
     * Outstanding dues, optionally class/section filtered.
     *
     * Pass $academicYearId to ask what a PAST session is still owed. Without
     * it this is the live roster's current debt, which is the everyday
     * question. With it, both halves have to move together: the roster comes
     * from that session's enrolment rows (a student who has since been
     * promoted is no longer "live", but their unpaid dues did not disappear
     * with the promotion), and the assignments are read across years and
     * filtered to the same session. Reading one half year-scoped and the
     * other not would silently pair this year's students with last year's
     * bills.
     *
     * @return array{rows: array<int,array{student:mixed, net:float, settled:float, due:float}>, total_due:float}
     */
    public function feesDue(?int $classId = null, ?int $sectionId = null, ?int $academicYearId = null): array
    {
        $records = ($academicYearId
                ? StudentRecord::allYears()->where('academic_year_id', $academicYearId)
                : StudentRecord::live())
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with('student')->orderBy('roll_no')->get()
            ->filter(fn ($r) => $r->student !== null);

        // One query for every assignment across all students instead of one
        // query per student — balance() itself stays untouched (its
        // discount/fine/refund math is too load-bearing to re-derive in
        // SQL), it's just fed pre-grouped, pre-eager-loaded assignments now.
        $assignmentsByStudent = ($academicYearId
                ? FeeAssignment::allYears()->where('academic_year_id', $academicYearId)
                : FeeAssignment::query())
            ->whereIn('student_id', $records->pluck('student_id'))
            ->with(['master', 'discounts', 'payments'])
            ->get()
            ->groupBy('student_id');

        $rows = [];
        $totalDue = 0.0;
        foreach ($records as $r) {
            $assignments = $assignmentsByStudent->get($r->student_id) ?? collect();

            $net = 0.0;
            $settled = 0.0;
            $due = 0.0;
            foreach ($assignments as $a) {
                $b = $this->fees->balance($a);
                $net += $b['net'];
                $settled += $b['settled'];
                $due += $b['due'];
            }

            if ($due <= 0) {
                continue; // only students who actually owe
            }

            $totalDue += $due;
            $rows[] = [
                'roll_no' => $r->roll_no,
                'student' => $r->student,
                'net' => round($net, 2),
                'settled' => round($settled, 2),
                'due' => round($due, 2),
            ];
        }

        return ['rows' => $rows, 'total_due' => round($totalDue, 2)];
    }

    // ---------------------------------------------------------------- Wallet

    /**
     * Wallet movements in a date range with credit/debit totals.
     *
     * @return array{transactions:Collection, total_credit:float, total_debit:float}
     */
    public function walletReport(string $from, string $to): array
    {
        $tx = $this->walletQuery($from, $to)->get();

        return [
            'transactions' => $tx,
            'total_credit' => (float) $tx->where('type', 'credit')->sum('amount'),
            'total_debit' => (float) $tx->where('type', 'debit')->sum('amount'),
        ];
    }

    public function walletQuery(string $from, string $to): \Illuminate\Database\Eloquent\Builder
    {
        return WalletTransaction::query()
            ->whereBetween('transacted_on', [$from, $to])
            ->with('wallet.user')
            ->orderBy('transacted_on')->orderBy('id');
    }
    // -------------------------------------------------------------- Examination

    /**
     * Computed results for an exam/class/section, ranked by stored position.
     *
     * @return Collection<int,ExamResult>
     */
    public function examResults(int $examId, int $classId, int $sectionId): Collection
    {
        return ExamResult::where('exam_id', $examId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')
            ->orderBy('position')
            ->get();
    }

    /** Top-N passing students of an exam/class/section (merit order). */
    public function meritList(int $examId, int $classId, int $sectionId, int $limit = 10): Collection
    {
        return $this->examResults($examId, $classId, $sectionId)
            ->where('is_pass', true)
            ->take($limit)
            ->values();
    }
}
