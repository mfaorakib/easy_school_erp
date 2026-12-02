<?php

namespace Modules\AcademicCore\Services;

use App\Core\Support\Context;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Support\OptionalSchema;
use Modules\AcademicCore\Support\RiskSettings;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Services\SettingService;

/**
 * Early-warning ("at risk") flags, computed from data the school already records.
 *
 * Every flag is {code, severity: info|warning|critical, label, detail, since}. The thresholds are
 * the school's own (RiskSettings, edited at Academic > At-risk students > Settings).
 *
 * Built for a whole school at once: each flag is ONE aggregate query across every student in
 * scope (never one query per student), so the At-risk page costs the same dozen queries for 30
 * students as for 1,500. flagsFor() is the same code with a one-student scope.
 *
 *   low_attendance   attendance % over the last N school days
 *   absent_streak    consecutive school days absent, ending at the latest school day
 *   late_arrivals    "late" marks in that same window
 *   fee_due          outstanding fees (FeeService::balance of every active-year assignment)
 *   fee_overdue      the oldest unpaid fee, in days past its due date
 *   failed_subjects  subjects failed in the latest exam
 *   failed_result    the latest exam result is a fail (shown only when failed_subjects is not)
 *   low_behaviour    behaviour points below -P over the last D days
 *   follow_up        a meeting follow-up (student care) that is due and not done
 */
class StudentRiskService
{
    public const CODES = [
        'low_attendance', 'absent_streak', 'late_arrivals',
        'fee_due', 'fee_overdue',
        'failed_subjects', 'failed_result',
        'low_behaviour', 'follow_up',
    ];

    /** Flags that are about money: hidden from a viewer who may not see fees. */
    public const FEE_CODES = ['fee_due', 'fee_overdue'];

    public const SEVERITIES = ['info', 'warning', 'critical'];

    public function __construct(
        private readonly RiskSettings $settings,
        private readonly FeeService $fees,
        private readonly SettingService $appSettings,
    ) {}

    /** @return array<string,int|float> */
    public function thresholds(): array
    {
        return $this->settings->all();
    }

    public static function severityRank(string $severity): int
    {
        return match ($severity) {
            'critical' => 3,
            'warning' => 2,
            'info' => 1,
            default => 0,
        };
    }

    /** @param list<array{severity:string}> $flags */
    public static function topSeverity(array $flags): ?string
    {
        $top = null;
        foreach ($flags as $flag) {
            if ($top === null || self::severityRank($flag['severity']) > self::severityRank($top)) {
                $top = $flag['severity'];
            }
        }

        return $top;
    }

    /**
     * One student's flags, worst first.
     *
     * @return list<array{code:string,severity:string,label:string,detail:string,since:?Carbon}>
     */
    public function flagsFor(Student $student, bool $includeFees = true): array
    {
        return $this->scan([$student->id], $includeFees)[$student->id] ?? [];
    }

    /**
     * The At-risk list: every flagged student in scope, worst first, plus the counts for the
     * header chips. One pass per flag (see scan()) and one extra query for the names.
     *
     * Filters: class_id, section_id, q (name / admission no) narrow WHO is scanned; flag (a code)
     * and severity keep only students with a flag of that code and/or severity (both given: the
     * same flag must match both). The counts always describe the scanned students BEFORE the
     * flag / severity filter, so the chips stay readable while one is selected.
     *
     * @param  array{class_id?:?int,section_id?:?int,q?:?string,flag?:?string,severity?:?string}  $filters
     * @return array{rows:list<array{id:int,name:string,flags:list<array>,top:string}>,counts:array{students:int,by_flag:array<string,int>,by_severity:array<string,int>}}
     */
    public function report(array $filters = [], bool $includeFees = true): array
    {
        $all = $this->scan($this->enrolledScope($filters), $includeFees);
        $names = Student::query()->whereIn('id', array_keys($all))->pluck('full_name', 'id');

        $byFlag = array_fill_keys(self::CODES, 0);
        $bySeverity = array_fill_keys(array_reverse(self::SEVERITIES), 0);
        $rows = [];

        foreach ($all as $studentId => $flags) {
            foreach ($flags as $flag) {
                $byFlag[$flag['code']]++;
            }
            $top = (string) self::topSeverity($flags);
            $bySeverity[$top]++;
            $rows[] = ['id' => (int) $studentId, 'name' => (string) ($names[$studentId] ?? ''), 'flags' => $flags, 'top' => $top];
        }

        $code = in_array($filters['flag'] ?? null, self::CODES, true) ? $filters['flag'] : null;
        $severity = in_array($filters['severity'] ?? null, self::SEVERITIES, true) ? $filters['severity'] : null;

        if ($code !== null || $severity !== null) {
            $rows = array_values(array_filter($rows, function ($row) use ($code, $severity) {
                foreach ($row['flags'] as $flag) {
                    if (($code === null || $flag['code'] === $code) && ($severity === null || $flag['severity'] === $severity)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        usort($rows, fn ($a, $b) => [self::severityRank($b['top']), count($b['flags']), mb_strtolower($a['name'])]
            <=> [self::severityRank($a['top']), count($a['flags']), mb_strtolower($b['name'])]);

        return ['rows' => $rows, 'counts' => ['students' => count($all), 'by_flag' => $byFlag, 'by_severity' => $bySeverity]];
    }

    /**
     * The students the At-risk page and the daily scan look at: active, and on the live roll of
     * the active year. A Builder that selects only `students.id` so it can serve as a sub-query
     * in every flag's query instead of a 1,500-id list.
     *
     * @param  array{class_id?:?int,section_id?:?int,q?:?string}  $filters
     */
    public function enrolledScope(array $filters = []): EloquentBuilder
    {
        $classId = (int) ($filters['class_id'] ?? 0) ?: null;
        $sectionId = (int) ($filters['section_id'] ?? 0) ?: null;
        $term = trim((string) ($filters['q'] ?? ''));

        return Student::query()
            ->select('students.id')
            ->where('students.is_active', true)
            ->whereHas('liveRecord', function ($r) use ($classId, $sectionId) {
                $r->when($classId, fn ($q) => $q->where('class_id', $classId))
                    ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId));
            })
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w->where('students.full_name', 'like', $like)
                    ->orWhere('students.admission_no', 'like', $like)
                    ->orWhere('students.unique_id', 'like', $like));
            });
    }

    /**
     * Flags for every student in scope, in one pass per flag.
     *
     * @param  array<int>|EloquentBuilder|QueryBuilder|null  $scope  student ids, or a query selecting them (default: everyone enrolled)
     * @return array<int,list<array{code:string,severity:string,label:string,detail:string,since:?Carbon}>> student id => flags (worst first); students with no flag are absent
     */
    public function scan(array|EloquentBuilder|QueryBuilder|null $scope = null, bool $includeFees = true): array
    {
        $scope ??= $this->enrolledScope();
        if (is_array($scope) && $scope === []) {
            return [];
        }

        $t = $this->thresholds();

        $found = [
            $this->attendanceFlags($scope, $t),
            $this->behaviourFlags($scope, $t),
            $this->examFlags($scope, $t),
            $this->followUpFlags($scope),
        ];
        if ($includeFees) {
            $found[] = $this->feeFlags($scope, $t);
        }

        $byStudent = [];
        foreach ($found as $flags) {
            foreach ($flags as $studentId => $list) {
                foreach ($list as $flag) {
                    $byStudent[$studentId][] = $flag;
                }
            }
        }

        foreach ($byStudent as $studentId => $flags) {
            usort($flags, fn ($a, $b) => [self::severityRank($b['severity']), array_search($a['code'], self::CODES, true)]
                <=> [self::severityRank($a['severity']), array_search($b['code'], self::CODES, true)]);
            $byStudent[$studentId] = $flags;
        }

        return $byStudent;
    }

    // ------------------------------------------------------------------ attendance

    /** @return array<int,list<array>> */
    private function attendanceFlags(array|EloquentBuilder|QueryBuilder $scope, array $t): array
    {
        // The school calendar: the most recent dates on which attendance was taken for anyone
        // (holidays excluded). "The last N school days" means these, not N calendar days, so a
        // long break does not make every student look absent.
        $lookback = max((int) $t['attendance_days'], (int) $t['absent_streak_critical'], (int) $t['absent_streak'], 30);

        $calendar = DB::table('student_attendances')
            ->whereNull('deleted_at')->whereNull('subject_id')->where('status', '!=', 'H')
            ->select('date')->distinct()->orderByDesc('date')->limit($lookback)
            ->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->all();

        if ($calendar === []) {
            return [];
        }

        $windowDays = min((int) $t['attendance_days'], count($calendar));
        $windowStart = $calendar[$windowDays - 1];
        $out = [];

        $rows = DB::table('student_attendances')
            ->whereNull('deleted_at')->whereNull('subject_id')->where('status', '!=', 'H')
            ->where('date', '>=', $windowStart)
            ->whereIn('student_id', $scope)
            ->selectRaw("student_id, COUNT(*) AS total, SUM(status IN ('P','L','F')) AS present, SUM(status = 'L') AS late")
            ->groupBy('student_id')
            ->get();

        foreach ($rows as $row) {
            $total = (int) $row->total;
            $present = (int) $row->present;
            $late = (int) $row->late;
            $since = Carbon::parse($windowStart);

            if ($total >= (int) $t['attendance_min_days']) {
                $pct = round($present / $total * 100, 2);

                if ($pct < (float) $t['attendance_below']) {
                    $out[$row->student_id][] = $this->flag(
                        'low_attendance',
                        $pct < (float) $t['attendance_critical_below'] ? 'critical' : 'warning',
                        __('p10.d_low_attendance', ['pct' => number_format($pct, 1), 'present' => $present, 'total' => $total, 'days' => $windowDays]),
                        $since,
                    );
                }
            }

            if ($late >= (int) $t['late_count']) {
                $out[$row->student_id][] = $this->flag(
                    'late_arrivals', 'info',
                    __('p10.d_late_arrivals', ['count' => $late, 'days' => $windowDays]),
                    $since,
                );
            }
        }

        // Absent streak: first find who has at least N absences in the calendar at all (cheap),
        // then read only their dates and count back from the latest school day.
        $needed = (int) $t['absent_streak'];
        $candidates = DB::table('student_attendances')
            ->whereNull('deleted_at')->whereNull('subject_id')->where('status', 'A')
            ->where('date', '>=', end($calendar))
            ->whereIn('student_id', $scope)
            ->groupBy('student_id')->havingRaw('COUNT(*) >= ?', [$needed])
            ->pluck('student_id')->all();

        if ($candidates !== []) {
            $absences = DB::table('student_attendances')
                ->whereNull('deleted_at')->whereNull('subject_id')->where('status', 'A')
                ->where('date', '>=', end($calendar))
                ->whereIn('student_id', $candidates)
                ->get(['student_id', 'date'])
                ->groupBy('student_id')
                ->map(fn ($rows) => array_flip($rows->map(fn ($r) => substr((string) $r->date, 0, 10))->all()));

            foreach ($absences as $studentId => $dates) {
                $streak = 0;
                $first = null;
                foreach ($calendar as $day) {            // newest first
                    if (! isset($dates[$day])) {
                        break;
                    }
                    $streak++;
                    $first = $day;
                }

                if ($streak >= $needed) {
                    $out[$studentId][] = $this->flag(
                        'absent_streak',
                        $streak >= (int) $t['absent_streak_critical'] ? 'critical' : 'warning',
                        __('p10.d_absent_streak', ['days' => $streak, 'since' => Carbon::parse($first)->translatedFormat('d M Y')]),
                        Carbon::parse($first),
                    );
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ fees

    /** @return array<int,list<array>> */
    private function feeFlags(array|EloquentBuilder|QueryBuilder $scope, array $t): array
    {
        // The active-year ledger — the very rows the fee-collect screen, the dashboard and the
        // reminders add up — each priced by FeeService::balance(), so a flag can never quote a
        // figure the ledger would not.
        $assignments = FeeAssignment::query()
            ->whereIn('student_id', $scope)
            ->with(['master', 'discounts', 'payments'])
            ->get();

        // A fee whose definition was trashed has no live master; balance() would look each one
        // up on its own. Fetch them together instead.
        $orphans = $assignments->filter(fn ($a) => $a->master === null)->pluck('fee_master_id')->unique()->all();
        if ($orphans !== []) {
            $trashed = FeeMaster::allYears()->withTrashed()->whereIn('id', $orphans)->get()->keyBy('id');
            foreach ($assignments as $a) {
                if ($a->master === null && $trashed->has($a->fee_master_id)) {
                    $a->setRelation('master', $trashed->get($a->fee_master_id));
                }
            }
        }

        $today = Carbon::today();
        $out = [];

        foreach ($assignments->groupBy('student_id') as $studentId => $rows) {
            $due = 0.0;
            $oldest = null;

            foreach ($rows as $assignment) {
                $balance = $this->fees->balance($assignment);
                if ($balance['due'] <= 0) {
                    continue;
                }
                $due += $balance['due'];

                $dueDate = $assignment->master?->due_date;
                if ($dueDate && $dueDate->lt($today) && ($oldest === null || $dueDate->lt($oldest))) {
                    $oldest = $dueDate->copy();
                }
            }

            $due = round($due, 2);
            if ($due > (float) $t['fee_due_above']) {
                $out[$studentId][] = $this->flag(
                    'fee_due',
                    $due > (float) $t['fee_due_critical_above'] ? 'critical' : 'warning',
                    __('p10.d_fee_due', ['amount' => $this->money($due)]),
                    $oldest,
                );
            }

            if ($oldest !== null) {
                $overdue = (int) $oldest->diffInDays($today);
                if ($overdue > (int) $t['fee_overdue_days']) {
                    $out[$studentId][] = $this->flag(
                        'fee_overdue',
                        $overdue > (int) $t['fee_overdue_critical_days'] ? 'critical' : 'warning',
                        __('p10.d_fee_overdue', ['days' => $overdue, 'date' => $oldest->translatedFormat('d M Y')]),
                        $oldest,
                    );
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ exams

    /** @return array<int,list<array>> */
    private function examFlags(array|EloquentBuilder|QueryBuilder $scope, array $t): array
    {
        $yearId = Context::academicYearId();

        // The latest result of each student this year: the one of the highest exam id.
        $latestIds = DB::table('exam_results')
            ->whereNull('deleted_at')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->whereIn('student_id', $scope)
            ->selectRaw('student_id, MAX(exam_id) AS exam_id')
            ->groupBy('student_id');

        $latest = DB::table('exam_results as r')
            ->joinSub($latestIds, 'm', fn ($j) => $j->on('m.student_id', '=', 'r.student_id')->on('m.exam_id', '=', 'r.exam_id'))
            ->join('exams as e', 'e.id', '=', 'r.exam_id')
            ->whereNull('r.deleted_at')
            ->select('r.student_id', 'r.exam_id', 'r.is_pass', 'r.created_at', 'e.name as exam_name')
            ->get();

        if ($latest->isEmpty()) {
            return [];
        }

        // Subjects failed in those exams: absent, or below the paper's pass mark, or below the
        // practical pass mark — the same three rules ExamResultService fails a subject on.
        $failed = DB::table('marks as k')
            ->join('exam_schedules as s', fn ($j) => $j
                ->on('s.exam_id', '=', 'k.exam_id')->on('s.subject_id', '=', 'k.subject_id')
                ->on('s.class_id', '=', 'k.class_id')->on('s.section_id', '=', 'k.section_id'))
            ->whereNull('k.deleted_at')->whereNull('s.deleted_at')
            ->whereIn('k.exam_id', $latest->pluck('exam_id')->unique()->all())
            ->whereIn('k.student_id', $scope)
            ->where(function ($q) {
                $q->where('k.is_absent', 1)
                    ->orWhereColumn('k.marks_obtained', '<', 's.pass_mark')
                    ->orWhere(fn ($p) => $p->where('s.practical_full_mark', '>', 0)
                        ->whereRaw('COALESCE(k.practical_marks, 0) < COALESCE(s.practical_pass_mark, 0)'));
            })
            ->selectRaw('k.student_id, k.exam_id, COUNT(*) AS failed')
            ->groupBy('k.student_id', 'k.exam_id')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->student_id.'-'.$r->exam_id => (int) $r->failed]);

        $out = [];
        foreach ($latest as $row) {
            $failedCount = $failed[$row->student_id.'-'.$row->exam_id] ?? 0;
            $since = $row->created_at ? Carbon::parse($row->created_at)->startOfDay() : null;

            if ($failedCount >= (int) $t['failed_subjects']) {
                $out[$row->student_id][] = $this->flag(
                    'failed_subjects',
                    $failedCount >= (int) $t['failed_subjects_critical'] ? 'critical' : 'warning',
                    __('p10.d_failed_subjects', ['count' => $failedCount, 'exam' => $row->exam_name]),
                    $since,
                );
            } elseif (! (bool) $row->is_pass) {
                $out[$row->student_id][] = $this->flag(
                    'failed_result', 'warning',
                    __('p10.d_failed_result', ['exam' => $row->exam_name]),
                    $since,
                );
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ behaviour

    /** @return array<int,list<array>> */
    private function behaviourFlags(array|EloquentBuilder|QueryBuilder $scope, array $t): array
    {
        $from = Carbon::today()->subDays((int) $t['behaviour_days'])->toDateString();
        $limit = (float) $t['behaviour_points'];

        $rows = DB::table('behaviour_records')
            ->whereNull('deleted_at')
            ->where('incident_date', '>=', $from)
            ->whereIn('student_id', $scope)
            ->selectRaw('student_id, SUM(points) AS points, COUNT(*) AS incidents, MIN(incident_date) AS since')
            ->groupBy('student_id')
            ->havingRaw('SUM(points) < ?', [-$limit])
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $points = (float) $row->points;
            $out[$row->student_id][] = $this->flag(
                'low_behaviour',
                $points < -(float) $t['behaviour_critical_points'] ? 'critical' : 'warning',
                __('p10.d_low_behaviour', [
                    'points' => rtrim(rtrim(number_format($points, 2), '0'), '.'),
                    'days' => (int) $t['behaviour_days'],
                    'incidents' => (int) $row->incidents,
                ]),
                Carbon::parse($row->since),
            );
        }

        return $out;
    }

    // ------------------------------------------------------------------ student care

    /** @return array<int,list<array>> */
    private function followUpFlags(array|EloquentBuilder|QueryBuilder $scope): array
    {
        if (! OptionalSchema::has('student_meetings')) {
            return [];
        }

        $rows = DB::table('student_meetings')
            ->whereNull('deleted_at')
            ->whereNotNull('follow_up_on')->where('follow_up_done', false)
            ->whereDate('follow_up_on', '<=', today())
            ->whereIn('student_id', $scope)
            ->selectRaw('student_id, COUNT(*) AS pending, MIN(follow_up_on) AS since')
            ->groupBy('student_id')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $since = Carbon::parse($row->since);
            // Deliberately says nothing about WHAT the meeting was about: it may be confidential.
            $out[$row->student_id][] = $this->flag(
                'follow_up', 'warning',
                __('p10.d_follow_up', ['count' => (int) $row->pending, 'date' => $since->translatedFormat('d M Y')]),
                $since,
            );
        }

        return $out;
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{code:string,severity:string,label:string,detail:string,since:?Carbon} */
    private function flag(string $code, string $severity, string $detail, ?Carbon $since): array
    {
        return [
            'code' => $code,
            'severity' => $severity,
            'label' => __('p10.flag_'.$code),
            'detail' => $detail,
            'since' => $since,
        ];
    }

    private function money(float $amount): string
    {
        $symbol = (string) ($this->appSettings->get('currency_symbol') ?: '৳');

        return $symbol.number_format($amount, 2);
    }
}
