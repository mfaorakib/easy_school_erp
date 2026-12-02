<?php

namespace Modules\Dashboard\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Communication\Models\Event;
use Modules\Communication\Models\Notice;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\GradeScale;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\FrontOffice\Models\AdmissionEnquiry;
use Modules\FrontOffice\Models\Complaint;
use Modules\HumanResource\Models\Staff;

/**
 * Aggregates live figures for the admin dashboard from across the modules.
 * Every read degrades gracefully — an empty module just yields zeros.
 */
class DashboardService
{
    /**
     * Several widgets are read on every single dashboard load but only need
     * to be accurate to within a couple of minutes, so a short cache turns
     * "N heavy aggregate queries per page view" into "N heavy queries per
     * 2 minutes, shared across every user viewing the dashboard."
     */
    private const CACHE_TTL = 120;

    public function __construct(
        private AccountingService $accounting,
        private FeeService $fees,
    ) {}

    /** @return array{students:int,teachers:int,staff:int,guardians:int,classes:int} */
    public function kpis(): array
    {
        return Cache::remember('dashboard:kpis', self::CACHE_TTL, fn () => [
            'students' => (int) StudentRecord::live()->distinct('student_id')->count('student_id'),
            'teachers' => (int) Staff::teachers()->count(),
            'staff' => (int) Staff::where('is_active', true)->count(),
            'guardians' => (int) Guardian::count(),
            'classes' => (int) SchoolClass::count(),
        ]);
    }

    /**
     * @return array{series:array<int,array{label:string,income:float,expense:float}>,
     *   income_month:float, expense_month:float, fees_month:float, bank_balance:float}
     */
    public function finance(int $months = 6): array
    {
        $months = in_array($months, [6, 12], true) ? $months : 6;

        return Cache::remember("dashboard:finance:{$months}", self::CACHE_TTL, function () use ($months) {
            $series = [];
            for ($i = $months - 1; $i >= 0; $i--) {
                $month = Carbon::now()->startOfMonth()->subMonths($i);
                $series[] = [
                    'label' => $month->format('M'),
                    'income' => $this->sum('income', $month),
                    'expense' => $this->sum('expense', $month),
                ];
            }

            $thisMonth = Carbon::now();
            $feesMonth = (float) FeePayment::whereYear('paid_on', $thisMonth->year)
                ->whereMonth('paid_on', $thisMonth->month)->sum('amount');

            $bank = (float) BankAccount::all()->sum(fn ($a) => $this->accounting->bankBalance($a));

            return [
                'series' => $series,
                'income_month' => $this->sum('income', $thisMonth),
                'expense_month' => $this->sum('expense', $thisMonth),
                'fees_month' => round($feesMonth, 2),
                'bank_balance' => round($bank, 2),
            ];
        });
    }

    /** @return array<int,array{label:string,amount:float}> fee collection total per day, oldest first. */
    public function feeCollectionTrend(int $days = 14): array
    {
        $days = in_array($days, [14, 30], true) ? $days : 14;

        return Cache::remember("dashboard:feeTrend:{$days}:".Carbon::today()->toDateString(), self::CACHE_TTL, function () use ($days) {
            $start = Carbon::today()->subDays($days - 1);

            $byDay = FeePayment::where('paid_on', '>=', $start->toDateString())
                ->selectRaw('paid_on, SUM(amount) as total')
                ->groupBy('paid_on')
                ->get()
                ->keyBy(fn ($r) => Carbon::parse($r->paid_on)->toDateString());

            $out = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $day = Carbon::today()->subDays($i);
                $row = $byDay->get($day->toDateString());
                $out[] = ['label' => $day->format('d M'), 'amount' => $row ? (float) $row->total : 0.0];
            }

            return $out;
        });
    }

    /** @return array{present:int,late:int,absent:int,half:int,total:int,rate:float} today's staff attendance. */
    public function staffAttendanceToday(): array
    {
        return Cache::remember('dashboard:staffAttendance:'.Carbon::today()->toDateString(), self::CACHE_TTL, fn () => $this->attendanceCounts(
            StaffAttendance::whereDate('date', Carbon::today())
        ));
    }

    private function sum(string $type, Carbon $month): float
    {
        return (float) AccountTransaction::where('type', $type)
            ->whereYear('transaction_date', $month->year)
            ->whereMonth('transaction_date', $month->month)
            ->sum('amount');
    }

    /** @return array{present:int,late:int,absent:int,half:int,total:int,rate:float} */
    public function attendanceToday(array $classIds = []): array
    {
        $cacheKey = 'dashboard:attendance:'.Carbon::today()->toDateString().':'.(empty($classIds) ? 'all' : implode('-', $classIds));

        return Cache::remember($cacheKey, self::CACHE_TTL, fn () => $this->attendanceCounts(
            StudentAttendance::whereDate('date', Carbon::today())
                ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
        ));
    }

    /** The raw single-letter code for a status that may arrive as an enum or a plain string. */
    private static function statusKey($status): string
    {
        return $status instanceof AttendanceStatus ? $status->value : (string) $status;
    }

    /** Counts each status via a single grouped SQL query rather than loading every row into PHP. */
    private function attendanceCounts($query): array
    {
        // `status` is cast to the AttendanceStatus enum, so pluck()ing it as a
        // key throws "Illegal offset type" — map the backed value out first.
        $counts = $query->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn ($r) => [self::statusKey($r->status) => (int) $r->total]);

        $p = (int) ($counts['P'] ?? 0);
        $l = (int) ($counts['L'] ?? 0);
        $a = (int) ($counts['A'] ?? 0);
        $f = (int) ($counts['F'] ?? 0);
        $total = $p + $l + $a + $f;
        $rate = $total > 0 ? round(($p + $l + $f * 0.5) / $total * 100, 1) : 0.0;

        return ['present' => $p, 'late' => $l, 'absent' => $a, 'half' => $f, 'total' => $total, 'rate' => $rate];
    }

    /** @return array<int,array{label:string,total:int}> live student count per class, in class position order. */
    public function studentsByClass(array $classIds = []): array
    {
        $cacheKey = 'dashboard:studentsByClass:'.(empty($classIds) ? 'all' : implode('-', $classIds));

        return Cache::remember($cacheKey, self::CACHE_TTL, fn () => StudentRecord::live()
            ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
            ->selectRaw('class_id, COUNT(DISTINCT student_id) as total')
            ->groupBy('class_id')
            ->with('schoolClass:id,name,position')
            ->get()
            ->sortBy(fn ($row) => optional($row->schoolClass)->position ?? 0)
            ->map(fn ($row) => ['label' => optional($row->schoolClass)->name ?? '—', 'total' => (int) $row->total])
            ->values()
            ->all());
    }

    /** @return array<int,array{label:string,rate:float}> today's attendance rate, oldest first. */
    public function attendanceTrend(int $days = 7, array $classIds = []): array
    {
        $cacheKey = "dashboard:attendanceTrend:{$days}:".Carbon::today()->toDateString().':'.(empty($classIds) ? 'all' : implode('-', $classIds));

        return Cache::remember($cacheKey, self::CACHE_TTL, fn () => $this->attendanceTrendUncached($days, $classIds));
    }

    private function attendanceTrendUncached(int $days, array $classIds = []): array
    {
        $start = Carbon::today()->subDays($days - 1);

        $byDay = StudentAttendance::where('date', '>=', $start)
            ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
            ->selectRaw('date, status, COUNT(*) as total')
            ->groupBy('date', 'status')
            ->get()
            ->groupBy(fn ($r) => $r->date->toDateString());

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $rows = $byDay->get($day->toDateString(), collect())
                ->mapWithKeys(fn ($r) => [self::statusKey($r->status) => (int) $r->total]);

            $p = (int) ($rows['P'] ?? 0);
            $l = (int) ($rows['L'] ?? 0);
            $a = (int) ($rows['A'] ?? 0);
            $f = (int) ($rows['F'] ?? 0);
            $total = $p + $l + $a + $f;
            $rate = $total > 0 ? round(($p + $l + $f * 0.5) / $total * 100, 1) : 0.0;

            $out[] = ['label' => $day->format('D'), 'rate' => $rate];
        }

        return $out;
    }

    /** The exam to default the result-distribution widget to: the newest active one, else the newest overall. */
    public function latestExam(): ?Exam
    {
        return Exam::active()->latest('id')->first() ?? Exam::latest('id')->first();
    }

    /**
     * Grade-wise result counts for one exam, best grade first (matches this
     * app's existing GradeScale::orderByDesc('mark_from') convention), plus
     * an overall pass rate. $classIds narrows to a teacher's own classes;
     * empty means school-wide.
     *
     * @return array{exam:?Exam, labels:array<int,string>, counts:array<int,int>, pass:int, fail:int, total:int, pass_rate:float}
     */
    public function examResultDistribution(?int $examId = null, array $classIds = []): array
    {
        $exam = $examId ? Exam::find($examId) : $this->latestExam();
        if (! $exam) {
            return ['exam' => null, 'labels' => [], 'counts' => [], 'pass' => 0, 'fail' => 0, 'total' => 0, 'pass_rate' => 0.0];
        }

        $cacheKey = 'dashboard:examResults:'.$exam->id.':'.(empty($classIds) ? 'all' : implode('-', $classIds));

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($exam, $classIds) {
            $byGrade = ExamResult::where('exam_id', $exam->id)
                ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
                ->selectRaw('grade, COUNT(*) as total')
                ->groupBy('grade')
                ->pluck('total', 'grade');

            $scales = GradeScale::orderByDesc('mark_from')->pluck('name');
            // A result graded outside the current GradeScale rows (an academic
            // year's scale changed after results were computed) must not
            // silently vanish from the chart — append any such grades too.
            $labels = $scales->concat($byGrade->keys()->diff($scales))->unique()->values();

            $pass = (int) ExamResult::where('exam_id', $exam->id)
                ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
                ->where('is_pass', true)->count();
            $total = (int) $byGrade->sum();

            return [
                'exam' => $exam,
                'labels' => $labels->all(),
                'counts' => $labels->map(fn ($g) => (int) ($byGrade[$g] ?? 0))->all(),
                'pass' => $pass,
                'fail' => $total - $pass,
                'total' => $total,
                'pass_rate' => $total > 0 ? round($pass / $total * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * Fee status breakdown (paid/partial/unpaid) across a set of students —
     * school-wide when $classIds is empty, else scoped to those classes'
     * live roster. Built on FeeService::ledgersFor(), the same per-assignment
     * balance() used by the guardian portal and fee-collect screens.
     *
     * @return array{paid:int, partial:int, unpaid:int, total_due:float, students_with_due:int}
     */
    public function feeDueStatus(array $classIds = []): array
    {
        $cacheKey = 'dashboard:feeDue:'.(empty($classIds) ? 'all' : implode('-', $classIds));

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($classIds) {
            $studentIds = StudentRecord::live()
                ->when($classIds, fn ($q) => $q->whereIn('class_id', $classIds))
                ->pluck('student_id')
                ->unique()
                ->all();

            if (empty($studentIds)) {
                return ['paid' => 0, 'partial' => 0, 'unpaid' => 0, 'total_due' => 0.0, 'students_with_due' => 0];
            }

            $ledgers = $this->fees->ledgersFor($studentIds);
            $rows = collect($ledgers)->flatten(1)->pluck('balance');

            $totalDue = (float) $rows->sum('due');
            $studentsWithDue = collect($ledgers)
                ->filter(fn ($rows) => collect($rows)->sum(fn ($r) => $r['balance']['due']) > 0)
                ->count();

            return [
                'paid' => $rows->where('status', 'paid')->count(),
                'partial' => $rows->where('status', 'partial')->count(),
                'unpaid' => $rows->where('status', 'unpaid')->count(),
                'total_due' => round($totalDue, 2),
                'students_with_due' => $studentsWithDue,
            ];
        });
    }

    /**
     * Class ids a teacher is scoped to for dashboard purposes: every class
     * they hold a subject assignment in, plus any class they are the class
     * teacher of. Empty for a non-teacher or a teacher with no assignments
     * yet, which callers treat as "show nothing" rather than "show everything".
     */
    public function teacherClassIds(Staff $staff): array
    {
        return Cache::remember("dashboard:teacherClasses:{$staff->id}", self::CACHE_TTL, function () use ($staff) {
            $subjectClasses = SubjectAssignment::where('teacher_id', $staff->id)
                ->where('is_active', true)
                ->pluck('class_id');

            $classTeacherClasses = ClassTeacherAssignment::whereHas(
                'teachers',
                fn ($q) => $q->where('staff.id', $staff->id)
            )->pluck('class_id');

            return $subjectClasses->concat($classTeacherClasses)->unique()->values()->all();
        });
    }

    /** @param  string|null  $role  narrow to the notices addressed to this role (null = every notice, for a super admin). */
    public function notices(int $limit = 5, ?string $role = null): Collection
    {
        return Notice::published()
            ->when($role !== null, fn ($q) => $q->forRole($role))
            ->latest('notice_date')->latest('id')->take($limit)->get();
    }

    public function upcomingEvents(int $limit = 5): Collection
    {
        return Event::where('start_date', '>=', Carbon::today())->orderBy('start_date')->take($limit)->get();
    }

    /**
     * A merged recent-activity feed from a few modules. Each source is included only when $user may
     * open the matching module (front office, fees) — the feed named people and amounts to anyone
     * with dashboard access. A null $user means "no filtering" (tests, internal use).
     *
     * @return array<int,array{icon:string,text:string,time:?Carbon,url?:string,can?:string}>
     */
    public function recentActivity(int $limit = 6, ?User $user = null): array
    {
        $items = collect();
        $may = fn (string $permission) => $user === null || $user->can($permission);

        if ($may('front_office.view')) {
            foreach (AdmissionEnquiry::latest('id')->take(4)->get() as $e) {
                $items->push(['icon' => 'fa-solid fa-pen-to-square', 'text' => 'Admission enquiry — '.$e->name, 'time' => $e->created_at]);
            }
        }
        if ($may('fees.view')) {
            foreach (FeePayment::with('assignment.student')->latest('id')->take(4)->get() as $p) {
                $student = optional($p->assignment)->student;
                $name = optional($student)->full_name ?? 'a student';
                $item = ['icon' => 'fa-solid fa-sack-dollar', 'text' => 'Fee payment '.number_format((float) $p->amount, 0).' — '.$name, 'time' => $p->created_at];
                if ($student) {
                    $item['url'] = route('academic.students.show', $student->id);
                    // The feed is built for everyone; the view only links it for someone who can open it.
                    $item['can'] = 'students.view';
                }
                $items->push($item);
            }
        }
        if ($may('front_office.view')) {
            foreach (Complaint::latest('id')->take(3)->get() as $c) {
                $items->push(['icon' => 'fa-solid fa-triangle-exclamation', 'text' => 'Complaint — '.$c->complainant_name, 'time' => $c->created_at]);
            }
        }

        return $items->sortByDesc('time')->take($limit)->values()->all();
    }
}
