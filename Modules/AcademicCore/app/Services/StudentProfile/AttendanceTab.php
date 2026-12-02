<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Foundation\Services\SettingService;
use Modules\Settings\Models\Holiday;

/**
 * Attendance across every session and every class the student was ever in.
 *
 * Everything is a GROUP BY — the all-time numbers, the per-session table, the month
 * table, the subject table — so a student with thousands of day-rows costs a handful
 * of small queries. Only the day log and one calendar month read individual rows.
 *
 * "Present" follows AttendanceStatus::isPresent() (P, L and half-day F); a holiday (H)
 * is not a school day, so it is left out of the percentage's denominator.
 */
final class AttendanceTab
{
    public const CODES = ['P', 'L', 'A', 'F', 'H'];

    private const PRESENT = ['P', 'L', 'F'];

    private const MONTHS_PER_PAGE = 12;

    /** Day-level rows (not subject-wise) per session, class, section and status — one query. */
    public static function rollup(ProfileContext $ctx): Collection
    {
        return $ctx->remember('att_rollup', fn () => DB::table('student_attendances')
            ->where('student_id', $ctx->student->id)
            ->whereNull('subject_id')
            ->whereNull('deleted_at')
            ->selectRaw('academic_year_id, class_id, section_id, status, count(*) as c')
            ->groupBy('academic_year_id', 'class_id', 'section_id', 'status')
            ->get());
    }

    /**
     * @return array{P:int,L:int,A:int,F:int,H:int,total:int}
     */
    public static function counts(Collection $rows, ?int $yearId = null): array
    {
        $out = ['P' => 0, 'L' => 0, 'A' => 0, 'F' => 0, 'H' => 0, 'total' => 0];

        foreach ($rows as $row) {
            if ($yearId !== null && (int) $row->academic_year_id !== $yearId) {
                continue;
            }
            if (isset($out[$row->status])) {
                $out[$row->status] += (int) $row->c;
                $out['total'] += (int) $row->c;
            }
        }

        return $out;
    }

    /** Attended school days as a percentage of school days (holidays excluded); null when there were none. */
    public static function percent(array $counts): ?float
    {
        $present = array_sum(array_map(fn ($c) => $counts[$c], self::PRESENT));
        $days = $present + $counts['A'];

        return $days > 0 ? round($present / $days * 100, 1) : null;
    }

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $rollup = self::rollup($ctx);
        $yearId = $ctx->yearId;

        $totals = self::counts($rollup);
        $selected = $yearId ? self::counts($rollup, $yearId) : $totals;

        // Per session, per class/section (a student who changed section mid-year gets one row per placement).
        $classIds = $rollup->pluck('class_id');
        $classNames = $ctx->classNames + Lookups::classes($classIds->diff(array_keys($ctx->classNames)));
        $sectionNames = $ctx->sectionNames + Lookups::sections($rollup->pluck('section_id')->diff(array_keys($ctx->sectionNames)));

        $perYear = $rollup
            ->groupBy(fn ($r) => $r->academic_year_id.'|'.$r->class_id.'|'.$r->section_id)
            ->map(function ($group) use ($ctx, $classNames, $sectionNames) {
                $first = $group->first();
                $counts = self::counts($group);

                return [
                    'year_id' => (int) $first->academic_year_id,
                    'year' => $ctx->yearTitle((int) $first->academic_year_id),
                    'class' => $classNames[$first->class_id] ?? '—',
                    'section' => $sectionNames[$first->section_id] ?? '—',
                    'counts' => $counts,
                    'percent' => self::percent($counts),
                    'start' => $ctx->years->get($first->academic_year_id)?->start_date?->timestamp ?? 0,
                ];
            })
            ->sortByDesc('start')
            ->values();

        $months = self::months($yearId, $ctx->student->id);

        // Calendar month: asked for, else the newest month with data, else this month.
        $cal = (string) $request->query('cal', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $cal)) {
            $cal = $months->keys()->first() ?? now()->format('Y-m');
        }

        $logMonth = (string) $request->query('month', '');
        $logMonth = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $logMonth) ? $logMonth : null;
        $logStatus = in_array($request->query('status'), self::CODES, true) ? $request->query('status') : null;

        $log = StudentAttendance::query()
            ->where('student_id', $ctx->student->id)
            ->whereNull('subject_id')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($logMonth, fn ($q) => $q->whereBetween('date', [$logMonth.'-01', Carbon::createFromFormat('Y-m-d', $logMonth.'-01')->endOfMonth()->toDateString()]))
            ->when($logStatus, fn ($q) => $q->where('status', $logStatus))
            ->orderByDesc('date')
            ->paginate(15, ['*'], 'att_page')
            ->withQueryString();

        $logClasses = Lookups::classes($log->getCollection()->pluck('class_id'));
        $logSections = Lookups::sections($log->getCollection()->pluck('section_id'));

        return [
            'totals' => $totals,
            'totalPercent' => self::percent($totals),
            'selected' => $selected,
            'selectedPercent' => self::percent($selected),
            'perYear' => $perYear,
            'months' => self::paginateMonths($months, $request),
            'monthOptions' => $months->keys()->mapWithKeys(fn ($ym) => [$ym => Carbon::createFromFormat('Y-m-d', $ym.'-01')->translatedFormat('F Y')])->all(),
            'calendar' => self::calendar($ctx, $cal, $months->keys()->all()),
            'log' => $log,
            'logClasses' => $logClasses,
            'logSections' => $logSections,
            'logMonth' => $logMonth,
            'logStatus' => $logStatus,
            'subjects' => self::subjects($ctx),
        ];
    }

    /**
     * Month by month (newest first): counts per status. One query.
     *
     * @return Collection<string,array{counts:array,percent:?float,label:string}> keyed "YYYY-MM"
     */
    private static function months(?int $yearId, int $studentId): Collection
    {
        $rows = DB::table('student_attendances')
            ->where('student_id', $studentId)
            ->whereNull('subject_id')
            ->whereNull('deleted_at')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->selectRaw("DATE_FORMAT(`date`, '%Y-%m') as ym, status, count(*) as c")
            ->groupBy('ym', 'status')
            ->orderByDesc('ym')
            ->get();

        return $rows->groupBy('ym')->map(function ($group, $ym) {
            $counts = ['P' => 0, 'L' => 0, 'A' => 0, 'F' => 0, 'H' => 0, 'total' => 0];
            foreach ($group as $row) {
                if (isset($counts[$row->status])) {
                    $counts[$row->status] += (int) $row->c;
                    $counts['total'] += (int) $row->c;
                }
            }

            return [
                'counts' => $counts,
                'percent' => self::percent($counts),
                'label' => Carbon::createFromFormat('Y-m-d', $ym.'-01')->translatedFormat('F Y'),
            ];
        });
    }

    private static function paginateMonths(Collection $months, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('mpage', 1));

        return new LengthAwarePaginator(
            $months->slice(($page - 1) * self::MONTHS_PER_PAGE, self::MONTHS_PER_PAGE),
            $months->count(),
            self::MONTHS_PER_PAGE,
            $page,
            ['path' => $request->url(), 'pageName' => 'mpage', 'query' => $request->except('mpage')],
        );
    }

    /** Day-by-day subject attendance (rows that carry a subject), when the school takes it. */
    private static function subjects(ProfileContext $ctx): Collection
    {
        $rows = DB::table('student_attendances')
            ->where('student_id', $ctx->student->id)
            ->whereNotNull('subject_id')
            ->whereNull('deleted_at')
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->selectRaw('subject_id, status, count(*) as c')
            ->groupBy('subject_id', 'status')
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $names = Lookups::subjects($rows->pluck('subject_id'));

        return $rows->groupBy('subject_id')->map(function ($group, $subjectId) use ($names) {
            $counts = self::counts($group);

            return ['subject' => $names[$subjectId] ?? '—', 'counts' => $counts, 'percent' => self::percent($counts)];
        })->sortBy('subject')->values();
    }

    /**
     * One month as a calendar grid (weeks start on Saturday, like the timetable).
     *
     * @return array{month:string,label:string,prev:?string,next:?string,weeks:list<list<?array>>}
     */
    private static function calendar(ProfileContext $ctx, string $ym, array $monthsWithData): array
    {
        $first = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        $last = $first->copy()->endOfMonth();

        $statuses = DB::table('student_attendances')
            ->where('student_id', $ctx->student->id)
            ->whereNull('subject_id')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->pluck('status', 'date')
            ->mapWithKeys(fn ($status, $date) => [substr((string) $date, 0, 10) => $status])
            ->all();

        $holidays = [];
        if (TableGuard::has('holidays')) {
            Holiday::allYears()
                ->whereDate('from_date', '<=', $last->toDateString())
                ->whereDate('to_date', '>=', $first->toDateString())
                ->get(['title', 'from_date', 'to_date'])
                ->each(function ($h) use (&$holidays, $first, $last) {
                    for ($d = $h->from_date->copy()->max($first); $d->lte($h->to_date->copy()->min($last)); $d->addDay()) {
                        $holidays[$d->toDateString()] = $h->title;
                    }
                });
        }

        $weekend = self::weekendDays();
        $today = now()->toDateString();

        $cells = array_fill(0, ($first->dayOfWeek + 1) % 7, null);

        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $date = $d->toDateString();
            $status = $statuses[$date] ?? null;
            $holiday = $holidays[$date] ?? null;

            $cells[] = [
                'day' => $d->day,
                'date' => $date,
                'status' => $status,
                'holiday' => $status === 'H' || $holiday !== null,
                'holiday_title' => $holiday,
                'weekend' => in_array(strtolower($d->englishDayOfWeek), $weekend, true),
                'today' => $date === $today,
                'future' => $date > $today,
            ];
        }

        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        // The neighbours are offered when they have data or are simply adjacent; the picker is not bounded by data.
        return [
            'month' => $ym,
            'label' => $first->translatedFormat('F Y'),
            'prev' => $first->copy()->subMonth()->format('Y-m'),
            'next' => $first->copy()->addMonth()->format('Y-m'),
            'weeks' => array_chunk($cells, 7),
            'hasData' => in_array($ym, $monthsWithData, true),
        ];
    }

    /** @return list<string> lowercase English weekday names the school is closed */
    private static function weekendDays(): array
    {
        try {
            $saved = app(SettingService::class)->get('weekend_days');
        } catch (\Throwable) {
            $saved = null;
        }

        return is_array($saved) && $saved !== []
            ? array_values(array_map(fn ($d) => strtolower((string) $d), $saved))
            : ['friday'];
    }
}
