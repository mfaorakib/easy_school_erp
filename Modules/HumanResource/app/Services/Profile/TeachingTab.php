<?php

namespace Modules\HumanResource\Services\Profile;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\NotebookCheck;
use Modules\Homework\Services\NotebookCheckService;
use Modules\Lesson\Models\Lesson;
use Modules\Lesson\Models\LessonTopic;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\ProxyClass;

/**
 * "Teaching log": what a teacher actually did, all recorded elsewhere and read back here.
 *
 *  - proxy classes they covered for others (given) and own classes someone else covered (received);
 *  - notebook checks (NotebookCheckService::summaryFor for the totals, plus a per-subject split);
 *  - homework they assigned and how much of it was evaluated;
 *  - lesson-plan progress.
 *
 * Everything is read across sessions (the profile's year picker decides the date range / session),
 * with the active-session scope switched off — last year's log must stay readable.
 */
final class TeachingTab
{
    /** Proxy numbers of the current calendar month for the KPI strip (not tied to the picked session). */
    public static function monthKpis(ProfileContext $ctx, ?User $user): array
    {
        return $ctx->remember('teaching_month', function () use ($ctx, $user) {
            $from = now()->startOfMonth()->toDateString();
            $to = now()->endOfMonth()->toDateString();
            $id = $ctx->staff->id;
            $out = ['proxy' => null, 'proxy_assigned' => 0, 'notebooks' => null];

            if (Tables::has('proxy_classes') && $user?->can('timetable.view')) {
                $given = ProxyClass::allYears()->givenBy($id)->between($from, $to);
                $out['proxy'] = (clone $given)->where('status', ProxyClass::STATUS_TAKEN)->count();
                $out['proxy_assigned'] = (clone $given)->where('status', ProxyClass::STATUS_ASSIGNED)->count();
            }

            if (Tables::has('notebook_checks') && $user?->can('homework.view')) {
                $out['notebooks'] = NotebookCheck::allYears()->by($id)->between($from, $to)->count();
            }

            return $out;
        });
    }

    public static function data(ProfileContext $ctx, Request $request, ?User $user): array
    {
        $sections = ProfileTabs::teachingSections($user);

        return [
            'sections' => $sections,
            'proxy' => in_array('proxy', $sections, true) ? self::proxy($ctx, $request) : null,
            'notebooks' => in_array('notebooks', $sections, true) ? self::notebooks($ctx) : null,
            'homework' => in_array('homework', $sections, true) ? self::homework($ctx) : null,
            'lessons' => in_array('lessons', $sections, true) ? self::lessons($ctx) : null,
        ];
    }

    // ------------------------------------------------------------------ proxy classes

    private static function proxy(ProfileContext $ctx, Request $request): array
    {
        $id = $ctx->staff->id;
        [$from, $to] = [$ctx->from(), $ctx->to()];

        $given = fn () => ProxyClass::allYears()->givenBy($id)->between($from, $to);
        $received = fn () => ProxyClass::allYears()->receivedBy($id)->between($from, $to);

        $totals = [
            'given' => $given()->count(),
            'taken' => $given()->where('status', ProxyClass::STATUS_TAKEN)->count(),
            'received' => $received()->count(),
        ];

        // Totals per month (YYYY-MM), both directions.
        $month = DB::raw('SUBSTR(proxy_classes.date, 1, 7)');
        $givenByMonth = $given()->select([DB::raw('SUBSTR(proxy_classes.date, 1, 7) as ym'), DB::raw('COUNT(*) as n')])->groupBy($month)->pluck('n', 'ym');
        $receivedByMonth = $received()->select([DB::raw('SUBSTR(proxy_classes.date, 1, 7) as ym'), DB::raw('COUNT(*) as n')])->groupBy($month)->pluck('n', 'ym');
        $months = $givenByMonth->keys()->merge($receivedByMonth->keys())->unique()->sortDesc()->values()
            ->map(fn ($ym) => ['month' => $ym, 'given' => (int) ($givenByMonth[$ym] ?? 0), 'received' => (int) ($receivedByMonth[$ym] ?? 0)]);

        $role = in_array($request->query('proxy'), ['given', 'received'], true) ? $request->query('proxy') : 'all';

        $list = ProxyClass::allYears()->live()
            ->when($role === 'given', fn ($q) => $q->where('substitute_teacher_id', $id))
            ->when($role === 'received', fn ($q) => $q->where('absent_teacher_id', $id))
            ->when($role === 'all', fn ($q) => $q->where(fn ($w) => $w->where('substitute_teacher_id', $id)->orWhere('absent_teacher_id', $id)))
            ->between($from, $to)
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(10, ['id', 'date', 'class_id', 'section_id', 'class_period_id', 'subject_id', 'absent_teacher_id', 'substitute_teacher_id', 'reason', 'status', 'notes'], 'px')
            ->withQueryString();

        $rows = $list->getCollection();
        $classes = Names::of(SchoolClass::class, $rows->pluck('class_id'));
        $sections = Names::of(Section::class, $rows->pluck('section_id'));
        $subjects = Names::of(Subject::class, $rows->pluck('subject_id'));
        $periods = Names::of(ClassPeriod::class, $rows->pluck('class_period_id'));
        $people = Names::staff($rows->pluck('absent_teacher_id')->merge($rows->pluck('substitute_teacher_id')));

        $list->setCollection($rows->map(function (ProxyClass $p) use ($id, $classes, $sections, $subjects, $periods, $people) {
            $gave = (int) $p->substitute_teacher_id === $id;

            return [
                'id' => $p->id,
                'date' => $p->date,
                'role' => $gave ? 'given' : 'received',
                'class' => $classes[$p->class_id] ?? '—',
                'section' => $sections[$p->section_id] ?? '—',
                'period' => $periods[$p->class_period_id] ?? '—',
                'subject' => $subjects[$p->subject_id] ?? '—',
                // "who": for a class they covered, whose it was; for their own class, who covered it.
                'other' => $people[$gave ? $p->absent_teacher_id : $p->substitute_teacher_id] ?? '—',
                'status' => $p->status,
                'reason' => $p->reason,
                'notes' => $p->notes,
            ];
        }));

        return ['totals' => $totals, 'months' => $months, 'list' => $list, 'role' => $role];
    }

    // ------------------------------------------------------------------ notebook checks

    private static function notebooks(ProfileContext $ctx): array
    {
        $id = $ctx->staff->id;
        [$from, $to] = [$ctx->from(), $ctx->to()];

        // The service's own summary (always across sessions: the date range is the session).
        $summary = app(NotebookCheckService::class)->summaryFor($id, $from, $to, 10, true);

        $perSubject = NotebookCheck::allYears()->by($id)->between($from, $to)
            ->selectRaw('class_id, section_id, subject_id, COUNT(*) as checks, SUM(checked_count) as students, MAX(check_date) as last_check')
            ->groupBy('class_id', 'section_id', 'subject_id')
            ->orderByDesc('last_check')->limit(50)->get();

        $recent = $summary['recent'];
        $classes = Names::of(SchoolClass::class, $perSubject->pluck('class_id')->merge($recent->pluck('class_id')));
        $sections = Names::of(Section::class, $perSubject->pluck('section_id')->merge($recent->pluck('section_id')));
        $subjects = Names::of(Subject::class, $perSubject->pluck('subject_id')->merge($recent->pluck('subject_id')));

        return [
            'summary' => $summary,
            'perSubject' => $perSubject->map(fn ($r) => [
                'class' => $classes[$r->class_id] ?? '—',
                'section' => $sections[$r->section_id] ?? '—',
                'subject' => $subjects[$r->subject_id] ?? '—',
                'checks' => (int) $r->checks,
                'students' => (int) $r->students,
                'last' => $r->last_check ? Carbon::parse($r->last_check) : null,
            ]),
            'recent' => $recent->map(fn (NotebookCheck $c) => [
                'check' => $c,
                'class' => $classes[$c->class_id] ?? '—',
                'section' => $sections[$c->section_id] ?? '—',
                'subject' => $subjects[$c->subject_id] ?? '—',
                // a check of another session is not reachable through the module's own (active-session) pages
                'linkable' => $ctx->activeYear !== null && (int) $c->academic_year_id === $ctx->activeYear->id,
            ]),
        ];
    }

    // ------------------------------------------------------------------ homework

    private static function homework(ProfileContext $ctx): array
    {
        $id = $ctx->staff->id;
        $base = fn () => Homework::allYears()->where('teacher_id', $id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $assigned = $base()->count();
        // "Evaluated" = the teacher has marked at least one student of it.
        $evaluated = $base()->whereExists(fn ($q) => $q->selectRaw('1')->from('homework_students')
            ->whereColumn('homework_students.homework_id', 'homeworks.id')->whereNull('homework_students.deleted_at'))->count();

        $recent = $base()->withCount([
            'students as marked_count',
            'students as complete_count' => fn ($q) => $q->where('is_complete', true),
        ])->orderByDesc('homework_date')->orderByDesc('id')->limit(10)
            ->get(['id', 'class_id', 'section_id', 'subject_id', 'title', 'homework_date', 'submission_date', 'academic_year_id']);

        $classes = Names::of(SchoolClass::class, $recent->pluck('class_id'));
        $sections = Names::of(Section::class, $recent->pluck('section_id'));
        $subjects = Names::of(Subject::class, $recent->pluck('subject_id'));

        return [
            'assigned' => $assigned,
            'evaluated' => $evaluated,
            'pending' => max(0, $assigned - $evaluated),
            'recent' => $recent->map(fn (Homework $h) => [
                'homework' => $h,
                'class' => $classes[$h->class_id] ?? '—',
                'section' => $sections[$h->section_id] ?? '—',
                'subject' => $subjects[$h->subject_id] ?? '—',
                'linkable' => $ctx->activeYear !== null && (int) $h->academic_year_id === $ctx->activeYear->id,
            ]),
        ];
    }

    // ------------------------------------------------------------------ lesson plans

    private static function lessons(ProfileContext $ctx): array
    {
        $id = $ctx->staff->id;
        $base = fn () => Lesson::allYears()->where('teacher_id', $id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $count = $base()->count();
        $topics = LessonTopic::query()->whereIn('lesson_id', $base()->select('lessons.id'))
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(is_complete), 0) as done')->first();
        $total = (int) ($topics->total ?? 0);
        $done = (int) ($topics->done ?? 0);

        $recent = $base()->withCount(['topics as topics_count', 'topics as completed_count' => fn ($q) => $q->where('is_complete', true)])
            ->orderByDesc('lesson_date')->orderByDesc('id')->limit(10)
            ->get(['id', 'class_id', 'section_id', 'subject_id', 'title', 'lesson_date', 'academic_year_id']);

        $classes = Names::of(SchoolClass::class, $recent->pluck('class_id'));
        $sections = Names::of(Section::class, $recent->pluck('section_id'));
        $subjects = Names::of(Subject::class, $recent->pluck('subject_id'));

        return [
            'lessons' => $count,
            'topics' => $total,
            'done' => $done,
            'progress' => $total > 0 ? (int) round($done / $total * 100) : 0,
            'recent' => $recent->map(fn (Lesson $l) => [
                'lesson' => $l,
                'class' => $classes[$l->class_id] ?? '—',
                'section' => $sections[$l->section_id] ?? '—',
                'subject' => $subjects[$l->subject_id] ?? '—',
                'progress' => $l->progress(),
                'linkable' => $ctx->activeYear !== null && (int) $l->academic_year_id === $ctx->activeYear->id,
            ]),
        ];
    }
}
