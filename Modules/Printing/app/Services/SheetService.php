<?php

namespace Modules\Printing\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Builder\Services\BuilderService;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\Foundation\Services\SettingService;
use Modules\HumanResource\Models\Staff;
use Modules\Settings\Models\Holiday;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\TimetableEntry;

/**
 * The data behind the "list" style printouts: class roster, attendance register, class and
 * teacher routines, fee due notices and the staff directory.
 *
 * Everything here is READ-ONLY and loads its relations up front (a 300-student class is a
 * handful of queries, never one per student). The cap is the same 300 the student pickers use.
 */
class SheetService
{
    /** Most students / notices / pages one print will hold. */
    public const CAP = 300;

    /** Most rows a roster or staff directory will hold (they are plain table rows, not pages). */
    public const LIST_CAP = 600;

    /** Days the school is closed every week when Settings never saved a weekend. */
    private const DEFAULT_WEEKEND = ['friday'];

    public function __construct(private FeeService $fees, private SettingService $settings) {}

    public function schoolName(): string
    {
        return \App\Support\School::name();
    }

    // ------------------------------------------------------------------ roster

    /**
     * Live students of a class (one section, or every section), grouped by section in roll order.
     *
     * @return array{class:?SchoolClass, groups:list<array{section:?Section, rows:list<array<string,mixed>>}>, total:int, truncated:bool}
     */
    public function roster(int $classId, ?int $sectionId): array
    {
        $records = StudentRecord::live()
            ->where('class_id', $classId)
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with(['student.guardian', 'student.gender', 'section'])
            ->orderBy('section_id')
            ->orderBy('roll_no')
            ->orderBy('id')
            ->limit(self::LIST_CAP + 1)
            ->get()
            ->filter(fn ($r) => $r->student !== null)
            ->unique('student_id')
            ->values();

        $truncated = $records->count() > self::LIST_CAP;
        $records = $records->take(self::LIST_CAP);

        $groups = $records->groupBy('section_id')
            ->map(fn (Collection $rows) => [
                'section' => $rows->first()->section,
                'rows' => $rows->map(fn ($r) => $this->rosterRow($r))->values()->all(),
            ])
            ->sortBy(fn ($g) => (string) ($g['section']?->name))
            ->values()
            ->all();

        return [
            'class' => SchoolClass::find($classId),
            'groups' => $groups,
            'total' => $records->count(),
            'truncated' => $truncated,
        ];
    }

    /** @return array<string,mixed> */
    private function rosterRow(StudentRecord $r): array
    {
        $s = $r->student;

        return [
            'roll' => $r->roll_no,
            'name' => $s->full_name,
            'admission_no' => $s->admission_no,
            'gender' => $s->gender?->name,
            'dob' => self::fmtDate($s->date_of_birth),
            'guardian_name' => self::guardianName($s->guardian),
            'guardian_phone' => self::guardianPhone($s->guardian) ?: $s->mobile,
            'photo' => $this->photoUrl($s),
        ];
    }

    /** "04 May 2012" with the month named in the current language (Latin digits). */
    public static function fmtDate(?\Illuminate\Support\Carbon $d): ?string
    {
        return $d?->copy()->locale(app()->getLocale())->translatedFormat('d M Y');
    }

    public static function guardianName(?Guardian $g): ?string
    {
        return self::firstFilled($g?->guardian_name, $g?->father_name, $g?->mother_name);
    }

    public static function guardianPhone(?Guardian $g): ?string
    {
        return self::firstFilled($g?->guardian_mobile, $g?->father_mobile, $g?->mother_mobile);
    }

    private static function firstFilled(?string ...$values): ?string
    {
        foreach ($values as $v) {
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        }

        return null;
    }

    private function photoUrl(Student $s): ?string
    {
        return method_exists($s, 'photoUrl') ? $s->photoUrl() : BuilderService::media($s->photo);
    }

    // ------------------------------------------------------------- attendance

    /**
     * The register for one class/section/month: students x days, with the weekend and holiday
     * columns marked, and (filled mode) each student's recorded status and totals.
     *
     * @return array<string,mixed>
     */
    public function attendanceSheet(int $classId, int $sectionId, string $month, bool $filled): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $days = $this->monthDays($start, $end);

        $records = StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student')
            ->orderBy('roll_no')->orderBy('id')
            ->limit(self::CAP + 1)
            ->get()
            ->filter(fn ($r) => $r->student !== null)
            ->unique('student_id')
            ->values();

        $truncated = $records->count() > self::CAP;
        $records = $records->take(self::CAP);

        // Daily attendance only (subject_id null), one query for the whole section.
        $marks = $filled && $records->isNotEmpty()
            ? StudentAttendance::whereIn('student_id', $records->pluck('student_id'))
                ->whereNull('subject_id')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->get(['student_id', 'date', 'status'])
                ->groupBy('student_id')
            : collect();

        $dayPresent = array_fill(1, count($days), 0);
        $dayAbsent = array_fill(1, count($days), 0);

        $rows = $records->map(function ($r) use ($marks, $filled, &$dayPresent, &$dayAbsent) {
            $cells = [];
            $present = $absent = $late = 0;

            if ($filled) {
                foreach ($marks->get($r->student_id, collect()) as $m) {
                    $code = $m->status?->value;
                    $day = (int) $m->date->day;
                    $cells[$day] = $code;
                    if ($m->status?->isPresent()) {
                        $present++;
                        $dayPresent[$day]++;
                    } elseif ($code === 'A') {
                        $absent++;
                        $dayAbsent[$day]++;
                    }
                    $late += $code === 'L' ? 1 : 0;
                }
            }

            $marked = $present + $absent;

            return [
                'roll' => $r->roll_no,
                'name' => $r->student->full_name,
                'cells' => $cells,
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'percent' => $marked > 0 ? round($present / $marked * 100, 1) : null,
            ];
        })->all();

        return [
            'class' => SchoolClass::find($classId),
            'section' => Section::find($sectionId),
            'month' => $start,
            'month_label' => $start->copy()->locale(app()->getLocale())->translatedFormat('F Y'),
            'filled' => $filled,
            'days' => $days,
            'rows' => $rows,
            'day_present' => $dayPresent,
            'day_absent' => $dayAbsent,
            'holidays' => collect($days)->filter(fn ($d) => $d['holiday'] !== null)->values()->all(),
            'working_days' => collect($days)->filter(fn ($d) => ! $d['off'])->count(),
            'truncated' => $truncated,
        ];
    }

    /**
     * Every day of the month with its weekday and whether it is closed (weekly holiday, or inside
     * a date range of the school's holiday list).
     *
     * @return list<array{day:int, dow:string, weekend:bool, holiday:?string, off:bool}>
     */
    private function monthDays(Carbon $start, Carbon $end): array
    {
        $weekend = $this->weekendDays();

        // The holiday list is per academic year; a register can be printed for a month that
        // belongs to another one, so read across years and let the dates decide.
        $holidays = Holiday::allYears()
            ->whereDate('from_date', '<=', $end->toDateString())
            ->whereDate('to_date', '>=', $start->toDateString())
            ->get();

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $dow = strtolower($d->englishDayOfWeek);
            $iso = $d->toDateString();
            $title = $holidays->first(
                fn ($h) => $iso >= $h->from_date->toDateString() && $iso <= $h->to_date->toDateString()
            )?->title;
            $isWeekend = in_array($dow, $weekend, true);

            $days[] = [
                'day' => (int) $d->day,
                'dow' => $dow,
                'weekend' => $isWeekend,
                'holiday' => $title,
                'off' => $isWeekend || $title !== null,
            ];
        }

        return $days;
    }

    /** @return list<string> lowercase English weekday names */
    public function weekendDays(): array
    {
        $saved = $this->settings->get('weekend_days');

        if (! is_array($saved) || $saved === []) {
            return self::DEFAULT_WEEKEND;
        }

        return array_values(array_map(fn ($d) => strtolower((string) $d), $saved));
    }

    // --------------------------------------------------------------- routines

    /**
     * A class's weekly routine: one grid per section ("all sections" = every section of the class).
     *
     * @return array<string,mixed>
     */
    public function classRoutines(int $classId, ?int $sectionId): array
    {
        $class = SchoolClass::find($classId);

        $entries = TimetableEntry::where('class_id', $classId)
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with(['subject', 'teacher', 'classroom'])
            ->get();

        $sections = $sectionId
            ? Section::whereKey($sectionId)->get()
            : Section::whereIn('id', $this->sectionIdsOf($classId, $entries))->orderBy('name')->limit(self::CAP)->get();

        $bySection = $entries->groupBy('section_id');
        $periods = $this->periods();
        $days = $this->routineDays($entries);

        $pages = $sections->map(fn (Section $s) => [
            'title' => ($class?->name ?? '').' - '.$s->name,
            'class' => $class,
            'section' => $s,
            'cells' => $this->cellsOf($bySection->get($s->id, collect())),
            'empty' => $bySection->get($s->id, collect())->isEmpty(),
        ])->values()->all();

        return ['pages' => $pages, 'periods' => $periods, 'days' => $days, 'truncated' => false];
    }

    /** Sections that belong to the class, plus any section that has a routine for it. */
    private function sectionIdsOf(int $classId, Collection $entries): array
    {
        $assigned = SchoolClass::whereKey($classId)->first()?->sections()->pluck('sections.id')->all() ?? [];

        return collect($assigned)->merge($entries->pluck('section_id'))->unique()->values()->all();
    }

    /**
     * One routine per teacher (a single teacher, or every teacher who has a period - the
     * teachers with nothing scheduled would only print an empty page).
     *
     * @return array<string,mixed>
     */
    public function teacherRoutines(?int $teacherId): array
    {
        $entries = TimetableEntry::query()
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId), fn ($q) => $q->whereNotNull('teacher_id'))
            ->with(['subject', 'schoolClass', 'section', 'classroom'])
            ->get();

        $byTeacher = $entries->groupBy('teacher_id');

        $teachers = Staff::whereIn('id', $teacherId ? [$teacherId] : $byTeacher->keys()->all())
            ->with(['designation', 'department'])
            ->orderBy('full_name')
            ->limit(self::CAP + 1)
            ->get();

        $truncated = $teachers->count() > self::CAP;

        $pages = $teachers->take(self::CAP)->map(fn (Staff $t) => [
            'teacher' => $t,
            'cells' => $this->cellsOf($byTeacher->get($t->id, collect())),
            'empty' => $byTeacher->get($t->id, collect())->isEmpty(),
        ])->values()->all();

        return ['pages' => $pages, 'periods' => $this->periods(), 'days' => $this->routineDays($entries), 'truncated' => $truncated];
    }

    private function periods(): Collection
    {
        return ClassPeriod::active()->ordered()->get();
    }

    /** @return array<string,TimetableEntry> keyed "periodId|day" */
    private function cellsOf(Collection $entries): array
    {
        return $entries->keyBy(fn ($e) => $e->class_period_id.'|'.$e->day)->all();
    }

    /**
     * The routine's columns: the Timetable module's working week, less any day the school has
     * set as its weekly holiday that nothing is scheduled on.
     *
     * @return list<string>
     */
    private function routineDays(Collection $entries): array
    {
        $weekend = $this->weekendDays();
        $used = $entries->pluck('day')->unique()->all();

        return array_values(array_filter(
            TimetableEntry::DAYS,
            fn ($d) => ! in_array($d, $weekend, true) || in_array($d, $used, true),
        ));
    }

    // ------------------------------------------------------------ due notices

    /**
     * One notice per student who owes money, read from the fees ledger (never written to).
     *
     * @param  list<int>|null  $studentIds  null = everyone in the class/section (or school) scope
     * @return array{notices:list<array<string,mixed>>, truncated:bool, scanned:int}
     */
    public function dueNotices(?array $studentIds, ?int $classId, ?int $sectionId, float $minDue = 0.0, int $maxLines = 0): array
    {
        $min = max(0.01, round($minDue, 2));
        $notices = [];
        $seen = [];
        $truncated = false;
        $scanned = 0;

        StudentRecord::live()
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with(['student.guardian', 'schoolClass', 'section'])
            ->orderBy('class_id')->orderBy('section_id')->orderBy('roll_no')->orderBy('id')
            ->chunk(100, function ($records) use (&$notices, &$seen, &$truncated, &$scanned, $min, $maxLines) {
                $records = $records->filter(fn ($r) => $r->student !== null && ! isset($seen[$r->student_id]));
                $ledgers = $this->fees->ledgersFor($records->pluck('student_id')->unique()->all());

                foreach ($records as $r) {
                    $seen[$r->student_id] = true;
                    $scanned++;

                    $notice = $this->noticeFor($r, $ledgers[$r->student_id] ?? [], $min, $maxLines);
                    if ($notice === null) {
                        continue;
                    }
                    if (count($notices) >= self::CAP) {
                        $truncated = true;

                        return false;
                    }
                    $notices[] = $notice;
                }

                return true;
            });

        return ['notices' => $notices, 'truncated' => $truncated, 'scanned' => $scanned];
    }

    /**
     * @param  array<int, array{assignment:\Modules\Fees\Models\FeeAssignment, balance:array}>  $ledger
     * @return array<string,mixed>|null null when the student owes less than $min
     */
    private function noticeFor(StudentRecord $r, array $ledger, float $min, int $maxLines): ?array
    {
        $lines = [];
        foreach ($ledger as $line) {
            $b = $line['balance'];
            if ($b['due'] <= 0) {
                continue;
            }
            $master = $line['assignment']->master;
            $lines[] = [
                'fee' => $master?->type?->name ?? $master?->group?->name ?? __('p2.fee'),
                'amount' => (float) $b['amount'],
                'discount' => (float) $b['discount'],
                'paid' => (float) $b['settled'],
                'due' => (float) $b['due'],
            ];
        }

        $total = round(array_sum(array_column($lines, 'due')), 2);
        if ($total < $min) {
            return null;
        }

        // A compact notice (three to a page) has room for a few lines: the rest are summed.
        $shown = $lines;
        $folded = 0;
        if ($maxLines > 0 && count($lines) > $maxLines) {
            $shown = array_slice($lines, 0, $maxLines - 1);
            $rest = array_slice($lines, $maxLines - 1);
            $folded = count($rest);
            $shown[] = [
                'fee' => __('p2.other_fees', ['n' => $folded]),
                'amount' => round(array_sum(array_column($rest, 'amount')), 2),
                'discount' => round(array_sum(array_column($rest, 'discount')), 2),
                'paid' => round(array_sum(array_column($rest, 'paid')), 2),
                'due' => round(array_sum(array_column($rest, 'due')), 2),
            ];
        }

        $s = $r->student;

        return [
            'student' => $s,
            'student_name' => $s->full_name,
            'admission_no' => $s->admission_no,
            'class' => $r->schoolClass?->name,
            'section' => $r->section?->name,
            'roll' => $r->roll_no,
            'guardian' => self::guardianName($s->guardian),
            'lines' => $shown,
            'total_due' => $total,
        ];
    }

    // -------------------------------------------------------- staff directory

    /**
     * Active staff, optionally of one department and/or designation.
     *
     * @return array{rows:Collection<int,Staff>, department:?string, designation:?string, truncated:bool}
     */
    public function staffDirectory(?int $departmentId, ?int $designationId): array
    {
        $rows = Staff::where('is_active', true)
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($designationId, fn ($q) => $q->where('designation_id', $designationId))
            ->with(['designation', 'department'])
            ->orderBy('full_name')->orderBy('id')
            ->limit(self::LIST_CAP + 1)
            ->get();

        $truncated = $rows->count() > self::LIST_CAP;
        $rows = $rows->take(self::LIST_CAP)->values();

        return [
            'rows' => $rows,
            'department' => $departmentId ? Department::find($departmentId)?->name : null,
            'designation' => $designationId ? Designation::find($designationId)?->title : null,
            'truncated' => $truncated,
        ];
    }
}
