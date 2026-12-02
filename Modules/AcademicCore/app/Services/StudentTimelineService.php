<?php

namespace Modules\AcademicCore\Services;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Support\OptionalSchema;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Services\SettingService;

/**
 * Everything that has happened to one student, newest first.
 *
 * Each source (promotions, fees, leave, behaviour, results, documents, library, homework,
 * attendance, student care ...) is read with ONE bounded query — newest SOURCE_CAP rows, in
 * the requested date range — and the results are merged in PHP. So the cost is a fixed
 * ~20 queries however many years of history the student has, and a source that is not
 * installed (no student-care tables, no notebook checks) is skipped, never a 500.
 *
 * An event is {at, type, kind, icon, title, detail, link, year, year_label}:
 *   type   one of TYPES (what the filter offers); kind is the specific thing (payment, refund ...)
 *   year   academic_year id — the record's own, or the session whose dates contain `at`
 *
 * What the viewer may see follows the permission that guards each module: money needs
 * fees.view, behaviour behaviour.view, results examination.results.view, and so on. Student
 * care (health visits, meetings, clubs and awards) follows the care module's own rule: nothing
 * without `studentcare.view`, and a CONFIDENTIAL meeting is invisible — not masked, absent —
 * without `studentcare.confidential`.
 */
class StudentTimelineService
{
    /** Newest rows read from any single source. A student with more than this in one source sees the newest. */
    public const SOURCE_CAP = 150;

    /** type => [icon, permission the viewer needs (null = students.view, which the page already requires)] */
    public const TYPES = [
        'academic' => ['fa-solid fa-graduation-cap', null],
        'attendance' => ['fa-solid fa-calendar-xmark', 'attendance.student.view'],
        'fees' => ['fa-solid fa-money-bill-wave', 'fees.view'],
        'leave' => ['fa-solid fa-person-walking-arrow-right', 'leave.view'],
        'behaviour' => ['fa-solid fa-scale-balanced', 'behaviour.view'],
        'exam' => ['fa-solid fa-file-pen', 'examination.results.view'],
        'documents' => ['fa-solid fa-file-lines', null],
        'library' => ['fa-solid fa-book', 'library.view'],
        'homework' => ['fa-solid fa-book-open-reader', 'homework.view'],
        'health' => ['fa-solid fa-heart-pulse', 'studentcare.view'],
        'meeting' => ['fa-solid fa-comments', 'studentcare.view'],
        'activity' => ['fa-solid fa-medal', 'studentcare.view'],
    ];

    /** @var Collection<int,AcademicYear>|null */
    private ?Collection $years = null;

    public function __construct(private readonly SettingService $settings) {}

    /**
     * The timeline filters out of a query string. The timeline lives inside the student profile,
     * which has query parameters of its own (`year`, `att_page` ...), so every one of the
     * timeline's is prefixed `tl_`: tl_type, tl_year, tl_from, tl_to (and tl_page).
     *
     * @param  array<string,mixed>  $query
     * @return array{type:mixed,year:mixed,from:mixed,to:mixed}
     */
    public static function filtersFrom(array $query): array
    {
        return ['type' => $query['tl_type'] ?? null, 'year' => $query['tl_year'] ?? null, 'from' => $query['tl_from'] ?? null, 'to' => $query['tl_to'] ?? null];
    }

    /** type => translated label, for the filter dropdown. */
    public static function typeOptions(): array
    {
        $out = [];
        foreach (array_keys(self::TYPES) as $type) {
            $out[$type] = __('p10.type_'.$type);
        }

        return $out;
    }

    /** id => title of every session, newest first — the year selector. */
    public function yearOptions(): array
    {
        return $this->years()->sortByDesc('start_date')->mapWithKeys(fn ($y) => [$y->id => $y->title])->all();
    }

    /**
     * One page of the timeline.
     *
     * @param  array{type?:string|array|null,year?:int|string|null,from?:?string,to?:?string}  $filters
     */
    public function for(Student $student, array $filters = [], int $perPage = 20, ?User $viewer = null, string $pageName = 'tl_page'): LengthAwarePaginator
    {
        $events = $this->events($student, $filters, $viewer);
        $page = Paginator::resolveCurrentPage($pageName);
        $perPage = max(1, min(100, $perPage));

        return (new LengthAwarePaginator(
            $events->forPage($page, $perPage)->values(),
            $events->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName],
        ))->withQueryString();
    }

    /**
     * The merged, filtered, newest-first list (at most SOURCE_CAP rows per source).
     *
     * @param  array{type?:string|array|null,year?:int|string|null,from?:?string,to?:?string}  $filters
     * @return Collection<int,array<string,mixed>>
     */
    public function events(Student $student, array $filters = [], ?User $viewer = null): Collection
    {
        $viewer ??= auth()->user();
        [$types, $year, $from, $to] = $this->normalise($filters);

        // A source the viewer may not read is left out entirely.
        $allowed = array_filter($types, function (string $type) use ($viewer) {
            $permission = self::TYPES[$type][1];

            return $permission === null || ($viewer !== null && $viewer->can($permission));
        });
        // Documents/health/meeting/activity are all "students.view" level, but a guest sees nothing.
        if ($viewer === null) {
            $allowed = [];
        }

        $confidential = $viewer !== null && $viewer->can('studentcare.confidential');
        $ctx = (object) ['from' => $from, 'to' => $to, 'confidential' => $confidential, 'viewer' => $viewer];

        $events = collect();
        foreach ($allowed as $type) {
            $events = $events->concat(match ($type) {
                'academic' => $this->academic($student, $ctx),
                'attendance' => $this->attendance($student, $ctx),
                'fees' => $this->fees($student, $ctx),
                'leave' => $this->leave($student, $ctx),
                'behaviour' => $this->behaviour($student, $ctx),
                'exam' => $this->exams($student, $ctx),
                'documents' => $this->documents($student, $ctx),
                'library' => $this->library($student, $ctx),
                'homework' => $this->homework($student, $ctx),
                'health' => $this->health($student, $ctx),
                'meeting' => $this->meetings($student, $ctx),
                'activity' => $this->activities($student, $ctx),
            });
        }

        return $events
            ->when($from, fn ($c) => $c->filter(fn ($e) => $e['at']->toDateString() >= $from))
            ->when($to, fn ($c) => $c->filter(fn ($e) => $e['at']->toDateString() <= $to))
            ->when($year, fn ($c) => $c->filter(fn ($e) => $e['year'] === $year))
            ->sortByDesc(fn ($e) => $e['at']->getTimestamp())
            ->values();
    }

    // ------------------------------------------------------------------ sources

    /** Admission, enrolment, class changes, promotions, graduation. */
    private function academic(Student $student, object $ctx): array
    {
        $out = [];

        $admitted = $student->admission_date ?? $student->created_at;
        if ($admitted) {
            $out[] = $this->event('academic', 'admission', Carbon::parse($admitted), __('p10.tl_admission'),
                __('p10.tl_admission_d', ['no' => $student->admission_no ?: '—']), null, $student->admission_year_id ? (int) $student->admission_year_id : null);
        }

        $promotions = DB::table('student_promotions as p')
            ->leftJoin('classes as pc', 'pc.id', '=', 'p.previous_class_id')
            ->leftJoin('classes as cc', 'cc.id', '=', 'p.current_class_id')
            ->where('p.student_id', $student->id)->whereNull('p.deleted_at')
            ->orderByDesc('p.created_at')->limit(self::SOURCE_CAP)
            ->get(['p.id', 'p.current_year_id', 'p.previous_year_id', 'p.academic_year_id', 'p.previous_roll_no', 'p.current_roll_no', 'p.result_status', 'p.created_at', 'pc.name as from_class', 'cc.name as to_class']);

        $promotedInto = [];
        foreach ($promotions as $p) {
            $yearId = (int) ($p->current_year_id ?: $p->academic_year_id) ?: null;
            if ($p->result_status === 'G') {
                $out[] = $this->event('academic', 'graduation', Carbon::parse($p->created_at),
                    __('p10.tl_graduated', ['class' => $p->from_class ?? '—']), null, null, (int) ($p->previous_year_id ?: $p->academic_year_id) ?: null);

                continue;
            }
            if ($yearId) {
                $promotedInto[$yearId] = true;
            }
            $out[] = $this->event('academic', 'promotion', Carbon::parse($p->created_at),
                __('p10.tl_promoted', ['from' => $p->from_class ?? '—', 'to' => $p->to_class ?? '—']),
                __('p10.tl_promoted_d', [
                    'result' => $p->result_status === 'P' ? __('p10.tl_result_passed') : __('p10.tl_result_not_passed'),
                    'roll' => $p->current_roll_no ?: '—',
                ]),
                null, $yearId);
        }

        // Enrolments: the first record of a session is the enrolment (unless a promotion already says
        // how the student got there); a later record in the same session is a move to another class/section.
        $records = DB::table('student_records as r')
            ->leftJoin('classes as c', 'c.id', '=', 'r.class_id')
            ->leftJoin('sections as s', 's.id', '=', 'r.section_id')
            ->where('r.student_id', $student->id)->whereNull('r.deleted_at')
            ->orderBy('r.id')->limit(self::SOURCE_CAP)
            ->get(['r.id', 'r.academic_year_id', 'r.class_id', 'r.section_id', 'r.roll_no', 'r.created_at', 'c.name as class_name', 's.name as section_name']);

        $seen = [];
        foreach ($records as $r) {
            $yearId = (int) $r->academic_year_id;
            $place = trim(($r->class_name ?? '—').' · '.($r->section_name ?? '—'));
            $detail = __('p10.tl_roll', ['roll' => $r->roll_no ?: '—']);

            if (! isset($seen[$yearId])) {
                $seen[$yearId] = [$r->class_id, $r->section_id];
                if (! isset($promotedInto[$yearId]) && $admitted && $yearId !== (int) $student->admission_year_id) {
                    $out[] = $this->event('academic', 'enrolment', Carbon::parse($r->created_at), __('p10.tl_enrolled', ['place' => $place]), $detail, null, $yearId);
                } elseif (! isset($promotedInto[$yearId])) {
                    // The admission year: the placement belongs on the admission event's heels.
                    $out[] = $this->event('academic', 'enrolment', Carbon::parse($r->created_at), __('p10.tl_enrolled', ['place' => $place]), $detail, null, $yearId);
                }
            } elseif ($seen[$yearId] !== [$r->class_id, $r->section_id]) {
                $seen[$yearId] = [$r->class_id, $r->section_id];
                $out[] = $this->event('academic', 'class_change', Carbon::parse($r->created_at), __('p10.tl_class_change', ['place' => $place]), $detail, null, $yearId);
            }
        }

        return $out;
    }

    /** Streaks of three or more absent school days: one event, on the first day of the streak. */
    private function attendance(Student $student, object $ctx): array
    {
        $rows = DB::table('student_attendances')
            ->where('student_id', $student->id)->whereNull('deleted_at')->whereNull('subject_id')->where('status', '!=', 'H')
            ->orderByDesc('date')->limit(self::SOURCE_CAP * 10)
            ->get(['date', 'status', 'academic_year_id'])
            ->reverse()->values();

        $out = [];
        $run = [];
        $flush = function () use (&$run, &$out) {
            if (count($run) >= 3) {
                $first = Carbon::parse($run[0]->date);
                $last = Carbon::parse($run[count($run) - 1]->date);
                $out[] = $this->event('attendance', 'absent_streak', $first,
                    __('p10.tl_absent_streak', ['days' => count($run)]),
                    __('p10.tl_absent_streak_d', ['from' => $first->translatedFormat('d M Y'), 'to' => $last->translatedFormat('d M Y')]),
                    null, (int) $run[0]->academic_year_id ?: null);
            }
            $run = [];
        };

        foreach ($rows as $row) {
            if ($row->status === 'A') {
                $run[] = $row;
            } else {
                $flush();
            }
        }
        $flush();

        return array_slice($out, -self::SOURCE_CAP);
    }

    /** Payments (and their refunds / voids), waivers and discounts, ad-hoc fines. */
    private function fees(Student $student, object $ctx): array
    {
        $out = [];

        $payments = DB::table('fee_payments as p')
            ->join('fee_assignments as a', 'a.id', '=', 'p.fee_assignment_id')
            ->leftJoin('fee_masters as m', 'm.id', '=', 'a.fee_master_id')
            ->leftJoin('fee_types as t', 't.id', '=', 'm.fee_type_id')
            ->where('a.student_id', $student->id)
            ->when($ctx->from, fn ($q) => $q->whereDate('p.paid_on', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('p.paid_on', '<=', $ctx->to))
            ->orderByDesc('p.paid_on')->orderByDesc('p.id')->limit(self::SOURCE_CAP)
            ->get(['p.id', 'p.receipt_no', 'p.amount', 'p.fine', 'p.discount', 'p.refunded_amount', 'p.paid_on', 'p.method', 'p.updated_at', 'p.deleted_at', 'p.void_reason', 'a.academic_year_id', 't.name as type_name']);

        foreach ($payments as $p) {
            $year = (int) $p->academic_year_id ?: null;
            $link = Route::has('fees.payments.receipt') && $p->deleted_at === null ? route('fees.payments.receipt', $p->id) : null;
            $what = $p->type_name ?: __('p10.tl_fee');

            $out[] = $this->event('fees', 'payment', Carbon::parse($p->paid_on),
                __('p10.tl_paid', ['amount' => $this->money((float) $p->amount + (float) $p->fine), 'what' => $what]),
                trim(__('p10.tl_receipt', ['no' => $p->receipt_no ?: '—', 'method' => $p->method ?: '—'])
                    .((float) $p->discount > 0 ? ' · '.__('p10.tl_waiver_part', ['amount' => $this->money((float) $p->discount)]) : '')),
                $link, $year);

            if ((float) $p->refunded_amount > 0) {
                // The ledger keeps only the running total, not when each refund happened: the row's last change is the best date there is.
                $out[] = $this->event('fees', 'refund', Carbon::parse($p->updated_at),
                    __('p10.tl_refunded', ['amount' => $this->money((float) $p->refunded_amount), 'what' => $what]),
                    __('p10.tl_receipt_only', ['no' => $p->receipt_no ?: '—']), $link, $year);
            }

            if ($p->deleted_at !== null) {
                $out[] = $this->event('fees', 'void', Carbon::parse($p->deleted_at),
                    __('p10.tl_voided', ['no' => $p->receipt_no ?: '—', 'amount' => $this->money((float) $p->amount)]),
                    $p->void_reason, null, $year);
            }
        }

        $waivers = DB::table('fee_assignment_discount as d')
            ->join('fee_assignments as a', 'a.id', '=', 'd.fee_assignment_id')
            ->join('fee_discounts as f', 'f.id', '=', 'd.fee_discount_id')
            ->leftJoin('fee_masters as m', 'm.id', '=', 'a.fee_master_id')
            ->leftJoin('fee_types as t', 't.id', '=', 'm.fee_type_id')
            ->where('a.student_id', $student->id)->whereNull('a.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate(DB::raw('COALESCE(d.applied_at, d.created_at)'), '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate(DB::raw('COALESCE(d.applied_at, d.created_at)'), '<=', $ctx->to))
            ->orderByDesc('d.id')->limit(self::SOURCE_CAP)
            ->get([DB::raw('COALESCE(d.applied_at, d.created_at) as at'), 'd.reason', 'd.reference_name', 'a.academic_year_id', 'f.name as discount', 'f.amount_type', 'f.amount', 't.name as type_name']);

        foreach ($waivers as $w) {
            $value = $w->amount_type === 'percentage'
                ? rtrim(rtrim(number_format((float) $w->amount, 2), '0'), '.').'%'
                : $this->money((float) $w->amount);
            $out[] = $this->event('fees', 'waiver', Carbon::parse($w->at),
                __('p10.tl_waiver', ['name' => $w->discount, 'value' => $value]),
                trim(($w->type_name ? $w->type_name.' · ' : '').($w->reason ?? '').($w->reference_name ? ' · '.__('p12.reference_short').': '.$w->reference_name : ''), ' ·'), null, (int) $w->academic_year_id ?: null);
        }

        $fines = DB::table('student_fines')
            ->where('student_id', $student->id)->whereNull('deleted_at')
            ->orderByDesc('fine_date')->orderByDesc('id')->limit(self::SOURCE_CAP)
            ->get(['id', 'reason', 'amount', 'fine_date', 'is_collected', 'collected_at', 'waived_at', 'waive_reason', 'reference_name', 'waive_reference_name', 'receipt_no', 'academic_year_id']);

        foreach ($fines as $f) {
            $year = (int) $f->academic_year_id ?: null;
            $out[] = $this->event('fees', 'fine', Carbon::parse($f->fine_date),
                __('p10.tl_fined', ['amount' => $this->money((float) $f->amount)]),
                trim($f->reason.($f->reference_name ? ' · '.__('p12.reference_short').': '.$f->reference_name : ''), ' ·'), null, $year);
            if ($f->is_collected && $f->collected_at) {
                $out[] = $this->event('fees', 'fine_paid', Carbon::parse($f->collected_at),
                    __('p10.tl_fine_paid', ['amount' => $this->money((float) $f->amount)]), $f->reason,
                    Route::has('fees.fines.receipt') ? route('fees.fines.receipt', $f->id) : null, $year);
            }
            if ($f->waived_at) {
                $out[] = $this->event('fees', 'fine_waived', Carbon::parse($f->waived_at),
                    __('p10.tl_fine_waived', ['amount' => $this->money((float) $f->amount)]),
                    trim(($f->waive_reason ?: $f->reason).($f->waive_reference_name ? ' · '.__('p12.reference_short').': '.$f->waive_reference_name : ''), ' ·'), null, $year);
            }
        }

        return $out;
    }

    private function leave(Student $student, object $ctx): array
    {
        $rows = DB::table('student_leave_applications as l')
            ->leftJoin('leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.student_id', $student->id)->whereNull('l.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('l.created_at', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('l.created_at', '<=', $ctx->to))
            ->orderByDesc('l.id')->limit(self::SOURCE_CAP)
            ->get(['l.id', 'l.from_date', 'l.to_date', 'l.days', 'l.reason', 'l.status', 'l.review_note', 'l.academic_year_id', 'l.created_at', 'l.updated_at', 't.name as type_name']);

        $out = [];
        foreach ($rows as $l) {
            $year = (int) $l->academic_year_id ?: null;
            $link = Route::has('leave.student.show') ? route('leave.student.show', $l->id) : null;
            $range = Carbon::parse($l->from_date)->translatedFormat('d M').' – '.Carbon::parse($l->to_date)->translatedFormat('d M Y');

            $out[] = $this->event('leave', 'leave_applied', Carbon::parse($l->created_at),
                __('p10.tl_leave_applied', ['days' => $l->days]),
                trim(($l->type_name ?? '').' · '.$range.($l->reason ? ' · '.Str::limit($l->reason, 120) : ''), ' ·'), $link, $year);

            if ($l->status !== 'pending') {
                $out[] = $this->event('leave', 'leave_'.$l->status, Carbon::parse($l->updated_at),
                    __('p10.tl_leave_'.$l->status), trim($range.($l->review_note ? ' · '.$l->review_note : ''), ' ·'), $link, $year);
            }
        }

        return $out;
    }

    private function behaviour(Student $student, object $ctx): array
    {
        $rows = DB::table('behaviour_records as b')
            ->leftJoin('behaviour_types as t', 't.id', '=', 'b.behaviour_type_id')
            ->where('b.student_id', $student->id)->whereNull('b.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('b.incident_date', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('b.incident_date', '<=', $ctx->to))
            ->orderByDesc('b.incident_date')->orderByDesc('b.id')->limit(self::SOURCE_CAP)
            ->get(['b.id', 'b.incident_date', 'b.comment', 'b.points', 'b.academic_year_id', 't.title']);

        return $rows->map(function ($b) {
            $points = (float) $b->points;
            $label = ($points > 0 ? '+' : '').rtrim(rtrim(number_format($points, 2), '0'), '.');

            return $this->event('behaviour', $points < 0 ? 'behaviour_negative' : 'behaviour_positive', Carbon::parse($b->incident_date),
                __('p10.tl_behaviour', ['title' => $b->title ?? '—', 'points' => $label]), $b->comment, null, (int) $b->academic_year_id ?: null);
        })->all();
    }

    private function exams(Student $student, object $ctx): array
    {
        $rows = DB::table('exam_results as r')
            ->join('exams as e', 'e.id', '=', 'r.exam_id')
            ->where('r.student_id', $student->id)->whereNull('r.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('r.created_at', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('r.created_at', '<=', $ctx->to))
            ->orderByDesc('r.id')->limit(self::SOURCE_CAP)
            ->get(['r.id', 'r.total_marks', 'r.total_full_mark', 'r.gpa', 'r.grade', 'r.is_pass', 'r.position', 'r.academic_year_id', 'r.created_at', 'e.name as exam']);

        return $rows->map(function ($r) {
            $pass = (bool) $r->is_pass;
            $detail = __('p10.tl_marks', ['got' => rtrim(rtrim(number_format((float) $r->total_marks, 2), '0'), '.'), 'of' => rtrim(rtrim(number_format((float) $r->total_full_mark, 2), '0'), '.')])
                .($pass ? ' · GPA '.number_format((float) $r->gpa, 2).($r->grade ? ' ('.$r->grade.')' : '') : '')
                .($r->position ? ' · '.__('p10.tl_position', ['n' => $r->position]) : '');

            return $this->event('exam', $pass ? 'result_pass' : 'result_fail', Carbon::parse($r->created_at),
                __($pass ? 'p10.tl_result_pass' : 'p10.tl_result_fail', ['exam' => $r->exam]), $detail, null, (int) $r->academic_year_id ?: null);
        })->all();
    }

    /** Documents uploaded to the file, and ID cards / certificates generated. */
    private function documents(Student $student, object $ctx): array
    {
        $out = [];

        $files = DB::table('student_documents as d')
            ->leftJoin('document_types as t', 't.id', '=', 'd.document_type_id')
            ->where('d.student_id', $student->id)->whereNull('d.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('d.created_at', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('d.created_at', '<=', $ctx->to))
            ->orderByDesc('d.id')->limit(self::SOURCE_CAP)
            ->get(['d.id', 'd.title', 'd.created_at', 't.name as type_name']);

        foreach ($files as $f) {
            $out[] = $this->event('documents', 'document', Carbon::parse($f->created_at),
                __('p10.tl_document', ['title' => $f->title]), $f->type_name,
                Route::has('academic.students.documents.file') ? route('academic.students.documents.file', [$student->id, $f->id]) : null);
        }

        if (OptionalSchema::has('document_generation_logs')) {
            $id = (int) $student->id;
            $logs = DB::table('document_generation_logs')
                ->where('holder_type', 'student')
                ->where(fn ($q) => $q->whereJsonContains('holder_ids', $id)->orWhereJsonContains('holder_ids', (string) $id))
                ->when($ctx->from, fn ($q) => $q->whereDate('generated_at', '>=', $ctx->from))
                ->when($ctx->to, fn ($q) => $q->whereDate('generated_at', '<=', $ctx->to))
                ->orderByDesc('generated_at')->limit(self::SOURCE_CAP)
                ->get(['id', 'document_type', 'template_id', 'generated_at']);

            $names = [
                'id_card' => $logs->where('document_type', 'id_card')->isEmpty() ? collect() : DB::table('id_card_templates')->whereIn('id', $logs->where('document_type', 'id_card')->pluck('template_id'))->pluck('name', 'id'),
                'certificate' => $logs->where('document_type', 'certificate')->isEmpty() ? collect() : DB::table('certificate_templates')->whereIn('id', $logs->where('document_type', 'certificate')->pluck('template_id'))->pluck('name', 'id'),
            ];

            foreach ($logs as $log) {
                $isCard = $log->document_type === 'id_card';
                $out[] = $this->event('documents', $isCard ? 'id_card' : 'certificate', Carbon::parse($log->generated_at),
                    __($isCard ? 'p10.tl_id_card' : 'p10.tl_certificate'),
                    ($names[$isCard ? 'id_card' : 'certificate'][$log->template_id] ?? null));
            }
        }

        return $out;
    }

    /** Books issued and returned (with any fine). The library knows a student only through their login. */
    private function library(Student $student, object $ctx): array
    {
        if (! $student->user_id || ! OptionalSchema::has('book_issues')) {
            return [];
        }

        $rows = DB::table('library_members as m')
            ->join('book_issues as i', 'i.library_member_id', '=', 'm.id')
            ->join('books as b', 'b.id', '=', 'i.book_id')
            ->where('m.user_id', $student->user_id)->where('m.type', 'student')->whereNull('i.deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('i.issue_date', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('i.issue_date', '<=', $ctx->to))
            ->orderByDesc('i.issue_date')->orderByDesc('i.id')->limit(self::SOURCE_CAP)
            ->get(['i.id', 'i.issue_date', 'i.due_date', 'i.return_date', 'i.fine', 'i.is_returned', 'b.title']);

        $out = [];
        foreach ($rows as $i) {
            $out[] = $this->event('library', 'book_issued', Carbon::parse($i->issue_date),
                __('p10.tl_book_issued', ['title' => $i->title]), __('p10.tl_due_on', ['date' => Carbon::parse($i->due_date)->translatedFormat('d M Y')]));

            if ($i->is_returned && $i->return_date) {
                $fine = (float) $i->fine;
                $out[] = $this->event('library', 'book_returned', Carbon::parse($i->return_date),
                    __('p10.tl_book_returned', ['title' => $i->title]), $fine > 0 ? __('p10.tl_book_fine', ['amount' => $this->money($fine)]) : null);
            }
        }

        return $out;
    }

    /** Homework handed in late or not at all, and notebook-check findings. */
    private function homework(Student $student, object $ctx): array
    {
        $out = [];
        $today = today()->toDateString();

        $rows = DB::table('homework_students as hs')
            ->join('homeworks as h', 'h.id', '=', 'hs.homework_id')
            ->leftJoin('subjects as s', 's.id', '=', 'h.subject_id')
            ->where('hs.student_id', $student->id)->whereNull('hs.deleted_at')->whereNull('h.deleted_at')
            ->where(function ($q) use ($today) {
                $q->where(fn ($w) => $w->where('hs.is_complete', 0)->where('h.submission_date', '<', $today))
                    ->orWhere(fn ($w) => $w->where('hs.is_complete', 1)->whereColumn('hs.evaluated_on', '>', 'h.submission_date'));
            })
            ->when($ctx->from, fn ($q) => $q->whereDate('h.submission_date', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('h.submission_date', '<=', $ctx->to))
            ->orderByDesc('h.submission_date')->limit(self::SOURCE_CAP)
            ->get(['hs.id', 'hs.is_complete', 'hs.comment', 'h.title', 'h.submission_date', 'h.academic_year_id', 's.name as subject']);

        foreach ($rows as $h) {
            $out[] = $this->event('homework', $h->is_complete ? 'homework_late' : 'homework_missing', Carbon::parse($h->submission_date),
                __($h->is_complete ? 'p10.tl_homework_late' : 'p10.tl_homework_missing', ['title' => $h->title]),
                trim(($h->subject ?? '').($h->comment ? ' · '.$h->comment : ''), ' ·'), null, (int) $h->academic_year_id ?: null);
        }

        if (OptionalSchema::has('notebook_check_students') && OptionalSchema::has('notebook_checks')) {
            $notes = DB::table('notebook_check_students as n')
                ->join('notebook_checks as c', 'c.id', '=', 'n.notebook_check_id')
                ->leftJoin('subjects as s', 's.id', '=', 'c.subject_id')
                ->where('n.student_id', $student->id)->whereNull('c.deleted_at')
                ->where(fn ($q) => $q->where('n.status', '!=', 'checked')->orWhere(fn ($w) => $w->whereNotNull('n.remark')->where('n.remark', '!=', '')))
                ->when($ctx->from, fn ($q) => $q->whereDate('c.check_date', '>=', $ctx->from))
                ->when($ctx->to, fn ($q) => $q->whereDate('c.check_date', '<=', $ctx->to))
                ->orderByDesc('c.check_date')->limit(self::SOURCE_CAP)
                ->get(['n.id', 'n.status', 'n.remark', 'c.check_date', 'c.academic_year_id', 's.name as subject']);

            foreach ($notes as $n) {
                $out[] = $this->event('homework', 'notebook', Carbon::parse($n->check_date),
                    __('p10.tl_notebook_'.($n->status ?: 'checked'), ['subject' => $n->subject ?? '—']), $n->remark, null, (int) $n->academic_year_id ?: null);
            }
        }

        return $out;
    }

    /** Sick-bay visits (readable with studentcare.view, like the care module's own list). */
    private function health(Student $student, object $ctx): array
    {
        if (! OptionalSchema::has('student_health_visits')) {
            return [];
        }

        $rows = DB::table('student_health_visits')
            ->where('student_id', $student->id)->whereNull('deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('visited_on', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('visited_on', '<=', $ctx->to))
            ->orderByDesc('visited_on')->orderByDesc('id')->limit(self::SOURCE_CAP)
            ->get(['id', 'visited_on', 'complaint', 'action_taken', 'sent_home', 'academic_year_id']);

        return $rows->map(fn ($v) => $this->event('health', 'health_visit', Carbon::parse($v->visited_on),
            __('p10.tl_health_visit', ['complaint' => $v->complaint]),
            trim(($v->action_taken ?? '').($v->sent_home ? ' · '.__('p10.tl_sent_home') : ''), ' ·'),
            null, (int) $v->academic_year_id ?: null))->all();
    }

    /** Parent meetings / counselling. A confidential one is not here at all without `studentcare.confidential`. */
    private function meetings(Student $student, object $ctx): array
    {
        if (! OptionalSchema::has('student_meetings')) {
            return [];
        }

        $rows = DB::table('student_meetings')
            ->where('student_id', $student->id)->whereNull('deleted_at')
            ->when(! $ctx->confidential, fn ($q) => $q->where('is_confidential', false))
            ->when($ctx->from, fn ($q) => $q->whereDate('meeting_on', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('meeting_on', '<=', $ctx->to))
            ->orderByDesc('meeting_on')->orderByDesc('id')->limit(self::SOURCE_CAP)
            ->get(['id', 'meeting_on', 'kind', 'attendees', 'summary', 'is_confidential', 'academic_year_id']);

        return $rows->map(fn ($m) => $this->event('meeting', 'meeting', Carbon::parse($m->meeting_on),
            __('p10.tl_meeting', ['kind' => __('p10.meeting_kind_'.$m->kind)]),
            trim(($m->attendees ? $m->attendees.' · ' : '').Str::limit((string) $m->summary, 140), ' ·'),
            null, (int) $m->academic_year_id ?: null))->all();
    }

    /** Clubs, sports, competitions and awards. */
    private function activities(Student $student, object $ctx): array
    {
        if (! OptionalSchema::has('student_activities')) {
            return [];
        }

        $rows = DB::table('student_activities')
            ->where('student_id', $student->id)->whereNull('deleted_at')
            ->when($ctx->from, fn ($q) => $q->whereDate('activity_date', '>=', $ctx->from))
            ->when($ctx->to, fn ($q) => $q->whereDate('activity_date', '<=', $ctx->to))
            ->orderByDesc('activity_date')->orderByDesc('id')->limit(self::SOURCE_CAP)
            ->get(['id', 'kind', 'title', 'level', 'position', 'activity_date', 'academic_year_id']);

        return $rows->map(fn ($a) => $this->event('activity', $a->kind === 'award' ? 'award' : 'activity', Carbon::parse($a->activity_date),
            __($a->kind === 'award' ? 'p10.tl_award' : 'p10.tl_activity', ['title' => $a->title]),
            trim(implode(' · ', array_filter([__('p10.activity_kind_'.$a->kind), $a->level ? __('p10.activity_level_'.$a->level) : null, $a->position])), ' ·'),
            null, (int) $a->academic_year_id ?: null))->all();
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string,mixed> */
    private function event(string $type, string $kind, Carbon $at, string $title, ?string $detail = null, ?string $link = null, ?int $year = null): array
    {
        $year ??= $this->yearAt($at)?->id;

        return [
            'at' => $at,
            'type' => $type,
            'kind' => $kind,
            'icon' => self::TYPES[$type][0],
            'title' => $title,
            'detail' => filled($detail) ? (string) $detail : null,
            'link' => $link,
            'year' => $year,
            'year_label' => $year ? ($this->years()->firstWhere('id', $year)?->title) : null,
        ];
    }

    /** @return Collection<int,AcademicYear> */
    private function years(): Collection
    {
        return $this->years ??= AcademicYear::query()->withTrashed()->orderBy('start_date')->get(['id', 'title', 'start_date', 'end_date']);
    }

    private function yearAt(Carbon $at): ?AcademicYear
    {
        $day = $at->toDateString();

        return $this->years()->first(fn ($y) => $y->start_date && $y->end_date && $y->start_date->toDateString() <= $day && $day <= $y->end_date->toDateString());
    }

    /** @return array{0:list<string>,1:?int,2:?string,3:?string} */
    private function normalise(array $filters): array
    {
        $types = array_values(array_intersect(array_keys(self::TYPES), array_filter((array) ($filters['type'] ?? []), 'is_string')));
        $types = $types === [] ? array_keys(self::TYPES) : $types;

        $date = function ($value): ?string {
            if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $value)->toDateString() === $value ? $value : null;
            } catch (\Throwable) {
                return null;
            }
        };

        $year = is_numeric($filters['year'] ?? null) ? (int) $filters['year'] : null;

        return [$types, $year ?: null, $date($filters['from'] ?? null), $date($filters['to'] ?? null)];
    }

    private function money(float $amount): string
    {
        $symbol = (string) ($this->settings->get('currency_symbol') ?: '৳');

        return $symbol.number_format($amount, 2);
    }
}
