<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\ClassTeacherMember;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Models\TimetableEntry;

/**
 * The student's OWN weekly routine and the subjects they study, for one session.
 *
 * The routine is the timetable of the class + section the student was enrolled in THAT
 * session (class, section, periods, subjects and rooms are stored per session, so every read
 * here bypasses the active-session scope). When the school splits a class into student
 * groups, a subject that belongs to another group's stream is left out of this student's grid.
 */
final class RoutineTab
{
    /**
     * Today's classes in the student's current class + section (the running session).
     *
     * @return array{day:string,entries:Collection}
     */
    public static function today(ProfileContext $ctx): array
    {
        return $ctx->remember('routine_today', function () use ($ctx) {
            $day = strtolower(now()->englishDayOfWeek);
            $record = $ctx->currentRecord;
            $active = $ctx->activeYear;

            if (! $record || ! $active || ! TableGuard::has('timetable_entries', 'class_periods')) {
                return ['day' => $day, 'entries' => collect()];
            }

            $rules = self::subjectRules($ctx->student, (int) $record->class_id, (int) $record->section_id, $active->id);
            $entries = TimetableEntry::allYears()
                ->where('academic_year_id', $active->id)
                ->where('class_id', $record->class_id)->where('section_id', $record->section_id)
                ->where('day', $day)
                ->get()
                ->filter(fn ($e) => $rules['visible']($e->subject_id))
                ->values();

            return ['day' => $day, 'entries' => $entries];
        });
    }

    /** Today's entries with their period, subject, teacher and room names (for the overview panel). */
    public static function todayDetailed(ProfileContext $ctx): array
    {
        $today = self::today($ctx);
        $entries = $today['entries'];

        if ($entries->isEmpty()) {
            return ['day' => $today['day'], 'rows' => collect()];
        }

        $periods = ClassPeriod::allYears()->withTrashed()->whereIn('id', $entries->pluck('class_period_id'))->get()->keyBy('id');
        $subjects = Lookups::subjects($entries->pluck('subject_id'));
        $teachers = Lookups::staff($entries->pluck('teacher_id'));

        $rows = $entries
            ->map(fn ($e) => [
                'period' => $periods->get($e->class_period_id),
                'subject' => $subjects[$e->subject_id] ?? '—',
                'teacher' => $teachers[$e->teacher_id] ?? null,
            ])
            ->sortBy(fn ($r) => [$r['period']?->position ?? 999, (string) ($r['period']?->start_time ?? '')])
            ->values();

        return ['day' => $today['day'], 'rows' => $rows];
    }

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $record = $ctx->yearRecord;
        $year = $ctx->year();

        if (! $record || ! $year) {
            return ['record' => null, 'year' => $year];
        }

        $classId = (int) $record->class_id;
        $sectionId = (int) $record->section_id;
        $rules = self::subjectRules($ctx->student, $classId, $sectionId, $year->id);

        $entries = TimetableEntry::allYears()
            ->where('academic_year_id', $year->id)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->get();

        $shown = $entries->filter(fn ($e) => $rules['visible']($e->subject_id))->values();

        $periods = ClassPeriod::allYears()->where('academic_year_id', $year->id)->where('is_active', true)->ordered()->get();
        $missing = $shown->pluck('class_period_id')->diff($periods->pluck('id'));
        if ($missing->isNotEmpty()) {
            $periods = $periods->concat(ClassPeriod::allYears()->withTrashed()->whereIn('id', $missing)->get())
                ->sortBy([['position', 'asc'], ['start_time', 'asc']])->values();
        }

        $days = collect(TimetableEntry::DAYS)->merge($shown->pluck('day'))->unique()->values()->all();

        $subjectNames = Lookups::subjects($shown->pluck('subject_id'));
        $teacherNames = Lookups::staff($shown->pluck('teacher_id'));
        $rooms = Lookups::names(\Modules\Timetable\Models\Classroom::class, $shown->pluck('classroom_id'), 'room_no');

        // The date whose substitute (proxy) teachers are marked on the grid: the one picked, else today
        // (running session only). Its weekday column is highlighted.
        $focus = self::focusDate($request, $ctx);
        $focusDay = $focus ? strtolower($focus->englishDayOfWeek) : null;
        $proxies = $focus ? self::proxies($year->id, $classId, $sectionId, $focus) : collect();
        $proxyNames = Lookups::staff($proxies->pluck('substitute_teacher_id'));

        $cells = [];
        foreach ($shown as $e) {
            $key = $e->class_period_id.'|'.$e->day;
            $proxy = ($focusDay && $e->day === $focusDay) ? $proxies->get($e->class_period_id) : null;

            $cells[$key] = [
                'subject' => $subjectNames[$e->subject_id] ?? '—',
                'teacher' => $teacherNames[$e->teacher_id] ?? null,
                'room' => $rooms[$e->classroom_id] ?? null,
                'covered_by' => $proxy ? ($proxyNames[$proxy->substitute_teacher_id] ?? null) : null,
            ];
        }

        $subjects = self::subjectList($ctx, $rules, $shown, $teacherNames);

        return [
            'record' => $record,
            'year' => $year,
            'periods' => $periods,
            'days' => $days,
            'cells' => $cells,
            'focusDay' => $focusDay,
            'focusDate' => $focus,
            'focusIsToday' => $focus?->isToday() ?? false,
            'dateMin' => $year->start_date?->toDateString(),
            'dateMax' => $year->end_date?->toDateString(),
            'subjects' => $subjects,
            'classTeachers' => self::classTeachers($year->id, $classId, $sectionId),
            'hasEntries' => $shown->isNotEmpty(),
            'hiddenCount' => $entries->count() - $shown->count(),
        ];
    }

    /**
     * Which subjects this student takes in a class + section for a session.
     *
     * @return array{assignments:Collection,mine:Collection,visible:\Closure}
     */
    public static function subjectRules(Student $student, int $classId, int $sectionId, int $yearId): array
    {
        $assignments = SubjectAssignment::allYears()
            ->where('academic_year_id', $yearId)
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->where('is_active', true)
            ->get();

        $mine = collect();
        if ($assignments->isNotEmpty()) {
            // A student's group is a per-session row; the same stream has the same NAME in every session.
            $groupIds = $assignments->pluck('student_group_id')->push($student->student_group_id)->filter()->unique();
            $names = $groupIds->isEmpty() ? [] : Lookups::groups($groupIds);
            $myName = $student->student_group_id ? mb_strtolower((string) ($names[$student->student_group_id] ?? '')) : null;

            $mine = $assignments->filter(function ($a) use ($student, $names, $myName) {
                if (! $a->student_group_id || (int) $a->student_group_id === (int) $student->student_group_id) {
                    return true;
                }

                return $myName !== null && $myName !== '' && mb_strtolower((string) ($names[$a->student_group_id] ?? '')) === $myName;
            })->values();
        }

        $allSubjects = $assignments->pluck('subject_id')->unique()->all();
        $mySubjects = $mine->pluck('subject_id')->unique()->all();

        // No assignments at all, or a subject nobody assigned: nothing says it is not theirs, so it shows.
        $visible = fn ($subjectId) => $assignments->isEmpty() || ! in_array($subjectId, $allSubjects) || in_array($subjectId, $mySubjects);

        return ['assignments' => $assignments, 'mine' => $mine, 'visible' => $visible];
    }

    /**
     * The subjects studied, each with its teacher: from the subject assignments when the school
     * keeps them, else from what the timetable shows.
     *
     * @return Collection<int,array{name:string,code:?string,teacher:?string,group:?string,periods:int}>
     */
    private static function subjectList(ProfileContext $ctx, array $rules, Collection $shown, array $entryTeachers): Collection
    {
        $perWeek = $shown->countBy('subject_id');

        if ($rules['mine']->isNotEmpty()) {
            $subjects = Subject::allYears()->withTrashed()->whereIn('id', $rules['mine']->pluck('subject_id'))->get()->keyBy('id');
            $teachers = Lookups::staff($rules['mine']->pluck('teacher_id'));
            $groups = Lookups::groups($rules['mine']->pluck('student_group_id'));

            return $rules['mine']
                ->map(fn ($a) => [
                    'name' => $subjects->get($a->subject_id)?->name ?? '—',
                    'code' => $subjects->get($a->subject_id)?->code,
                    'teacher' => $teachers[$a->teacher_id] ?? null,
                    'group' => $a->student_group_id ? ($groups[$a->student_group_id] ?? null) : null,
                    'periods' => (int) ($perWeek[$a->subject_id] ?? 0),
                ])
                ->sortBy('name')->values();
        }

        $subjects = Subject::allYears()->withTrashed()->whereIn('id', $shown->pluck('subject_id')->unique())->get()->keyBy('id');

        return $shown->groupBy('subject_id')
            ->map(fn ($rows, $subjectId) => [
                'name' => $subjects->get($subjectId)?->name ?? '—',
                'code' => $subjects->get($subjectId)?->code,
                'teacher' => collect($rows)->map(fn ($e) => $entryTeachers[$e->teacher_id] ?? null)->filter()->unique()->implode(', ') ?: null,
                'group' => null,
                'periods' => $rows->count(),
            ])
            ->sortBy('name')->values();
    }

    /** @return list<string> names of the class teacher(s) of a class + section in a session */
    private static function classTeachers(int $yearId, int $classId, int $sectionId): array
    {
        if (! TableGuard::has('class_teacher_assignments', 'class_teacher_members')) {
            return [];
        }

        $ids = ClassTeacherMember::whereIn(
            'class_teacher_assignment_id',
            ClassTeacherAssignment::allYears()
                ->where('academic_year_id', $yearId)->where('class_id', $classId)->where('section_id', $sectionId)
                ->where('is_active', true)->select('id'),
        )->pluck('teacher_id');

        return array_values(Lookups::staff($ids));
    }

    /** The date picked in ?date= (inside the session), else today when the running session is shown. */
    private static function focusDate(Request $request, ProfileContext $ctx): ?Carbon
    {
        $raw = (string) $request->query('date', '');
        $year = $ctx->year();

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            try {
                $date = Carbon::createFromFormat('Y-m-d', $raw)->startOfDay();
            } catch (\Throwable) {
                $date = null;
            }

            if ($date && $year && $date->gte($year->start_date?->copy()->startOfDay() ?? $date) && $date->lte($year->end_date?->copy()->endOfDay() ?? $date)) {
                return $date;
            }
        }

        return $ctx->isActiveYear() ? now()->startOfDay() : null;
    }

    /** The substitute (proxy) teachers of one date by period, if the school uses proxy classes. */
    private static function proxies(int $yearId, int $classId, int $sectionId, Carbon $date): Collection
    {
        if (! TableGuard::has('proxy_classes') || ! class_exists(ProxyClass::class)) {
            return collect();
        }

        return ProxyClass::allYears()
            ->where('academic_year_id', $yearId)
            ->whereDate('date', $date->toDateString())
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->where('status', '!=', 'cancelled')
            ->get(['class_period_id', 'substitute_teacher_id'])
            ->keyBy('class_period_id');
    }
}
