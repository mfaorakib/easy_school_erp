<?php

namespace Modules\HumanResource\Services\Profile;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\ClassTeacherMember;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Services\ProxyService;

/**
 * "Classes & Routine": what a teacher teaches in a session (class / section / subject, with how many
 * students sit in each class), the classes they are class teacher of, and their weekly routine grid.
 *
 * Classes, sections, subjects, periods and the timetable are stored per session, so every read here
 * bypasses the active-session scope and names are resolved through Names (a relation would be null for
 * last year's class). The grid can be turned into the "effective week" of any date: slots a substitute
 * took are marked "Covered by X" and the periods this teacher took for someone else are added
 * ("Proxy for Y") — the same markers the Timetable module's teacher page draws.
 */
final class ClassesTab
{
    /**
     * Cheap counts for the KPI strip: distinct classes+sections and subjects taught, and periods per week.
     *
     * @return array{classes:int,subjects:int,periods:int}
     */
    public static function counts(ProfileContext $ctx): array
    {
        return $ctx->remember('classes_counts', function () use ($ctx) {
            $yearId = $ctx->effectiveYearId();
            $out = ['classes' => 0, 'subjects' => 0, 'periods' => 0];

            if (! $yearId) {
                return $out;
            }

            if (Tables::has('subject_assignments')) {
                $row = SubjectAssignment::allYears()
                    ->where('teacher_id', $ctx->staff->id)->where('academic_year_id', $yearId)->where('is_active', true)
                    ->selectRaw('COUNT(DISTINCT class_id, section_id) as cs, COUNT(DISTINCT subject_id) as sub')
                    ->first();
                $out['classes'] = (int) ($row->cs ?? 0);
                $out['subjects'] = (int) ($row->sub ?? 0);
            }

            if (Tables::has('timetable_entries')) {
                $out['periods'] = TimetableEntry::allYears()
                    ->where('teacher_id', $ctx->staff->id)->where('academic_year_id', $yearId)->count();
            }

            return $out;
        });
    }

    public static function data(ProfileContext $ctx, Request $request, ?User $user): array
    {
        $yearId = $ctx->effectiveYearId();
        $staffId = $ctx->staff->id;

        $assignments = Tables::has('subject_assignments') && $yearId
            ? SubjectAssignment::allYears()->where('teacher_id', $staffId)->where('academic_year_id', $yearId)->where('is_active', true)
                ->get(['id', 'class_id', 'section_id', 'subject_id', 'student_group_id'])
            : collect();

        $classTeacherOf = self::classTeacherOf($staffId, $yearId);

        // One row per class + section: the subjects taught there and the head-count.
        $pairs = $assignments->map(fn ($a) => [(int) $a->class_id, (int) $a->section_id])
            ->merge($classTeacherOf->map(fn ($a) => [(int) $a->class_id, (int) $a->section_id]))
            ->unique(fn ($p) => $p[0].'-'.$p[1])->values();

        $classNames = Names::of(SchoolClass::class, $pairs->pluck(0));
        $sectionNames = Names::of(Section::class, $pairs->pluck(1));
        $subjectNames = Names::of(Subject::class, $assignments->pluck('subject_id'));
        $groupNames = Tables::has('student_groups') ? Names::of(StudentGroup::class, $assignments->pluck('student_group_id')) : [];

        $students = self::studentCounts($pairs, $yearId);
        $classTeacherKeys = $classTeacherOf->mapWithKeys(fn ($a) => [$a->class_id.'-'.$a->section_id => true]);

        $rows = $pairs->map(function ($p) use ($assignments, $classNames, $sectionNames, $subjectNames, $groupNames, $students, $classTeacherKeys) {
            $key = $p[0].'-'.$p[1];

            return [
                'class' => $classNames[$p[0]] ?? '—',
                'section' => $sectionNames[$p[1]] ?? '—',
                'subjects' => $assignments->filter(fn ($a) => (int) $a->class_id === $p[0] && (int) $a->section_id === $p[1])
                    ->map(fn ($a) => ($subjectNames[$a->subject_id] ?? '—').($a->student_group_id && ($groupNames[$a->student_group_id] ?? null) ? ' ('.$groupNames[$a->student_group_id].')' : ''))
                    ->unique()->sort()->values()->all(),
                'students' => $students[$key] ?? 0,
                'class_teacher' => isset($classTeacherKeys[$key]),
            ];
        })->sortBy(fn ($r) => mb_strtolower($r['class'].' '.$r['section']))->values();

        $canRoutine = Tables::has('timetable_entries', 'class_periods') && $user?->can('timetable.view');

        return [
            'yearId' => $yearId,
            'year' => $yearId ? $ctx->years->get($yearId) : null,
            'rows' => $rows,
            'counts' => self::counts($ctx),
            'classTeacher' => $rows->where('class_teacher', true)->values(),
            'routine' => $canRoutine && $yearId ? self::routine($ctx, $request, $yearId) : null,
        ];
    }

    /** @return Collection<int,ClassTeacherAssignment> */
    private static function classTeacherOf(int $staffId, ?int $yearId): Collection
    {
        if (! $yearId || ! Tables::has('class_teacher_assignments', 'class_teacher_members')) {
            return collect();
        }

        return ClassTeacherAssignment::allYears()
            ->where('academic_year_id', $yearId)->where('is_active', true)
            ->whereIn('id', ClassTeacherMember::where('teacher_id', $staffId)->select('class_teacher_assignment_id'))
            ->get(['id', 'class_id', 'section_id']);
    }

    /** @return array<string,int> "class-section" => students enrolled in that session */
    private static function studentCounts(Collection $pairs, ?int $yearId): array
    {
        if ($pairs->isEmpty() || ! $yearId || ! Tables::has('student_records')) {
            return [];
        }

        return StudentRecord::allYears()
            ->where('academic_year_id', $yearId)
            ->whereIn('class_id', $pairs->pluck(0))->whereIn('section_id', $pairs->pluck(1))
            ->selectRaw('class_id, section_id, COUNT(*) as n')->groupBy('class_id', 'section_id')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->class_id.'-'.$r->section_id => (int) $r->n])
            ->all();
    }

    /**
     * The weekly grid of one session. `?date=` turns it into that week's effective routine.
     *
     * @return array<string,mixed>
     */
    private static function routine(ProfileContext $ctx, Request $request, int $yearId): array
    {
        $year = $ctx->years->get($yearId);
        $staffId = $ctx->staff->id;

        $entries = TimetableEntry::allYears()
            ->where('teacher_id', $staffId)->where('academic_year_id', $yearId)
            ->get(['id', 'class_id', 'section_id', 'day', 'class_period_id', 'subject_id', 'classroom_id']);

        $periods = ClassPeriod::allYears()->where('academic_year_id', $yearId)->where('is_active', true)->ordered()->get();

        // The effective week: proxies laid over the regular grid.
        $proxy = class_exists(ProxyService::class) && Tables::has('proxy_classes') ? app(ProxyService::class) : null;
        $focus = $proxy?->parseDate($request->query('date'));
        $week = $focus ? $proxy->weekDates($focus) : null;

        $covered = [];
        $extra = [];
        if ($proxy && $week) {
            $proxies = ProxyClass::allYears()->live()
                ->between(reset($week)->toDateString(), end($week)->toDateString())
                ->where(fn ($q) => $q->where('absent_teacher_id', $staffId)->orWhere('substitute_teacher_id', $staffId))
                ->get(['id', 'date', 'class_id', 'section_id', 'class_period_id', 'subject_id', 'absent_teacher_id', 'substitute_teacher_id', 'status']);

            foreach ($proxies as $p) {
                $key = $p->class_period_id.'|'.$proxy->weekdayOf($p->date);
                if ((int) $p->absent_teacher_id === $staffId && (int) $p->substitute_teacher_id !== $staffId) {
                    $covered[$key] = $p;
                }
                if ((int) $p->substitute_teacher_id === $staffId) {
                    $extra[$key][] = $p;
                }
            }
        }

        $periodIds = $entries->pluck('class_period_id')->merge(collect($extra)->flatten(1)->pluck('class_period_id'))->merge(collect($covered)->pluck('class_period_id'));
        $missing = $periodIds->unique()->diff($periods->pluck('id'));
        if ($missing->isNotEmpty()) {
            $periods = $periods->concat(ClassPeriod::allYears()->withTrashed()->whereIn('id', $missing)->get())
                ->sortBy([['position', 'asc'], ['start_time', 'asc']])->values();
        }

        $everyProxy = collect($extra)->flatten(1)->concat(collect($covered)->values());
        $classNames = Names::of(SchoolClass::class, $entries->pluck('class_id')->merge($everyProxy->pluck('class_id')));
        $sectionNames = Names::of(Section::class, $entries->pluck('section_id')->merge($everyProxy->pluck('section_id')));
        $subjectNames = Names::of(Subject::class, $entries->pluck('subject_id')->merge($everyProxy->pluck('subject_id')));
        $rooms = Names::of(Classroom::class, $entries->pluck('classroom_id'), 'room_no');
        $people = Names::staff($everyProxy->pluck('absent_teacher_id')->merge($everyProxy->pluck('substitute_teacher_id')));

        $days = collect(TimetableEntry::DAYS)->merge($entries->pluck('day'))->unique()->values()->all();

        // cell key "period|day" => list of items
        $cells = [];
        foreach ($entries as $e) {
            $key = $e->class_period_id.'|'.$e->day;
            $cov = $covered[$key] ?? null;
            $cells[$key][] = [
                'kind' => 'class',
                'subject' => $subjectNames[$e->subject_id] ?? '—',
                'class' => $classNames[$e->class_id] ?? '—',
                'section' => $sectionNames[$e->section_id] ?? '—',
                'room' => $rooms[$e->classroom_id] ?? null,
                'covered_by' => $cov ? ($people[$cov->substitute_teacher_id] ?? '—') : null,
            ];
        }
        foreach ($covered as $key => $p) {
            // Their slot may have since left the timetable: still show who covered it.
            if (! isset($cells[$key])) {
                $cells[$key][] = [
                    'kind' => 'class', 'subject' => $subjectNames[$p->subject_id] ?? '—', 'class' => $classNames[$p->class_id] ?? '—',
                    'section' => $sectionNames[$p->section_id] ?? '—', 'room' => null, 'covered_by' => $people[$p->substitute_teacher_id] ?? '—',
                ];
            }
        }
        foreach ($extra as $key => $list) {
            foreach ($list as $p) {
                $cells[$key][] = [
                    'kind' => 'proxy', 'subject' => $subjectNames[$p->subject_id] ?? '—', 'class' => $classNames[$p->class_id] ?? '—',
                    'section' => $sectionNames[$p->section_id] ?? '—', 'room' => null, 'proxy_for' => $people[$p->absent_teacher_id] ?? '—',
                ];
            }
        }

        // Workload: periods a day (own classes that were not covered, plus proxy periods taken) and per week.
        $perDay = array_fill_keys($days, 0);
        foreach ($cells as $key => $items) {
            $day = substr($key, strpos($key, '|') + 1);
            foreach ($items as $item) {
                if ($item['kind'] === 'proxy' || empty($item['covered_by'])) {
                    $perDay[$day] = ($perDay[$day] ?? 0) + 1;
                }
            }
        }

        // Which weekday to highlight: the picked date, else today (running session only).
        $highlight = $focus ?? ($ctx->isActiveYear() ? Carbon::now() : null);

        return [
            'periods' => $periods,
            'days' => $days,
            'cells' => $cells,
            'perDay' => $perDay,
            'total' => array_sum($perDay),
            'hasEntries' => $entries->isNotEmpty(),
            'week' => $week,
            'effective' => $week !== null,
            'focus' => $focus,
            'highlightDay' => $highlight ? strtolower($highlight->englishDayOfWeek) : null,
            'highlightIsToday' => $focus === null && $highlight !== null,
            'canProxy' => $proxy !== null,
            'dateMin' => $year?->start_date?->toDateString(),
            'dateMax' => $year?->end_date?->toDateString(),
        ];
    }
}
