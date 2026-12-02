<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * Homework set for the student's class (one session or all), how each piece was marked, and
 * — when the school keeps notebook checks — what the teachers found in the student's notebooks.
 *
 * Homework belongs to a class + section, not to a student: a row in homework_students only
 * appears once the teacher has marked the piece, so "marked" = such a row exists, "pending" =
 * not marked yet and still before its submission date, "overdue" = not marked and past it.
 */
final class HomeworkTab
{
    public const STATUSES = ['pending', 'overdue', 'marked', 'complete'];

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $placements = $ctx->placements();
        $today = now()->toDateString();
        $status = in_array($request->query('hw_status'), self::STATUSES, true) ? $request->query('hw_status') : null;

        $base = function () use ($ctx, $placements) {
            return DB::table('homeworks as h')
                ->leftJoin('homework_students as hs', function ($j) use ($ctx) {
                    $j->on('hs.homework_id', '=', 'h.id')
                        ->where('hs.student_id', $ctx->student->id)
                        ->whereNull('hs.deleted_at');
                })
                ->whereNull('h.deleted_at')
                ->where(function ($q) use ($placements) {
                    // No enrolment, no class homework: match nothing rather than everything.
                    $q->whereRaw('1 = 0');
                    foreach ($placements as $p) {
                        $q->orWhere(fn ($w) => $w->where('h.class_id', $p['class_id'])
                            ->where('h.section_id', $p['section_id'])
                            ->where('h.academic_year_id', $p['academic_year_id']));
                    }
                });
        };

        $counts = $base()->selectRaw(
            'count(*) as assigned, sum(hs.id is not null) as marked, sum(hs.is_complete = 1) as complete, '
            .'sum(hs.id is null and h.submission_date >= ?) as pending, sum(hs.id is null and h.submission_date < ?) as overdue',
            [$today, $today],
        )->first();

        $list = $base()
            ->when($status === 'pending', fn ($q) => $q->whereNull('hs.id')->where('h.submission_date', '>=', $today))
            ->when($status === 'overdue', fn ($q) => $q->whereNull('hs.id')->where('h.submission_date', '<', $today))
            ->when($status === 'marked', fn ($q) => $q->whereNotNull('hs.id'))
            ->when($status === 'complete', fn ($q) => $q->where('hs.is_complete', 1))
            ->select('h.id', 'h.title', 'h.homework_date', 'h.submission_date', 'h.evaluation_marks', 'h.subject_id', 'h.teacher_id', 'h.academic_year_id',
                'hs.id as hs_id', 'hs.is_complete', 'hs.obtained_marks', 'hs.comment', 'hs.evaluated_on')
            ->orderByDesc('h.submission_date')->orderByDesc('h.id')
            ->paginate(10, ['*'], 'hw_page')
            ->withQueryString();

        $rows = $list->getCollection();
        $subjects = Lookups::subjects($rows->pluck('subject_id'));
        $teachers = Lookups::staff($rows->pluck('teacher_id'));

        $list->setCollection($rows->map(fn ($r) => [
            'title' => $r->title,
            'subject' => $subjects[$r->subject_id] ?? '—',
            'teacher' => $teachers[$r->teacher_id] ?? null,
            'given' => $r->homework_date ? Carbon::parse($r->homework_date) : null,
            'due' => $r->submission_date ? Carbon::parse($r->submission_date) : null,
            'year' => $ctx->yearTitle((int) $r->academic_year_id),
            'state' => $r->hs_id
                ? ($r->is_complete ? 'complete' : 'marked')
                : ($r->submission_date && $r->submission_date < $today ? 'overdue' : 'pending'),
            'marks' => $r->obtained_marks,
            'out_of' => $r->evaluation_marks,
            'comment' => $r->comment,
        ]));

        return [
            'counts' => $counts,
            'list' => $list,
            'hwStatus' => $status,
            'notebooks' => self::notebooks($ctx),
        ];
    }

    /** Notebook checks for this student — null when the school's install has no such tables. */
    private static function notebooks(ProfileContext $ctx): ?array
    {
        if (! TableGuard::has('notebook_checks', 'notebook_check_students')) {
            return null;
        }

        $base = fn () => DB::table('notebook_check_students as s')
            ->join('notebook_checks as c', 'c.id', '=', 's.notebook_check_id')
            ->where('s.student_id', $ctx->student->id)
            ->whereNull('c.deleted_at')
            ->when($ctx->yearId, fn ($q) => $q->where('c.academic_year_id', $ctx->yearId));

        $byStatus = $base()->selectRaw('s.status, count(*) as n')->groupBy('s.status')->pluck('n', 'status')->all();

        $list = $base()
            ->select('c.check_date', 'c.kind', 'c.remarks', 'c.subject_id', 'c.teacher_id', 's.status', 's.remark', 's.marks', 's.grade')
            ->orderByDesc('c.check_date')->orderByDesc('c.id')
            ->paginate(10, ['*'], 'nb_page')
            ->withQueryString();

        $rows = $list->getCollection();
        $subjects = Lookups::subjects($rows->pluck('subject_id'));
        $teachers = Lookups::staff($rows->pluck('teacher_id'));

        $list->setCollection($rows->map(fn ($r) => [
            'date' => $r->check_date ? Carbon::parse($r->check_date) : null,
            'kind' => self::label('nb_kind_', $r->kind),
            'subject' => $subjects[$r->subject_id] ?? '—',
            'teacher' => $teachers[$r->teacher_id] ?? null,
            'status' => $r->status,
            'status_label' => self::label('nb_status_', $r->status),
            'remark' => $r->remark ?: $r->remarks,
            'marks' => $r->marks,
            'grade' => $r->grade,
        ]));

        return [
            'byStatus' => $byStatus,
            'total' => array_sum($byStatus),
            'list' => $list,
            'statusLabels' => collect($byStatus)->mapWithKeys(fn ($n, $s) => [$s => self::label('nb_status_', $s)])->all(),
        ];
    }

    /** A translated word for a stored code, falling back to the code made readable. */
    private static function label(string $prefix, ?string $code): string
    {
        $code = (string) $code;

        return Lang::has('p5.'.$prefix.$code) ? __('p5.'.$prefix.$code) : ucwords(str_replace('_', ' ', $code));
    }
}
