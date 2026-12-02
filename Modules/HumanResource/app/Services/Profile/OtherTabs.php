<?php

namespace Modules\HumanResource\Services\Profile;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Access\Models\ActivityLog;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\DocumentIssuance;
use Modules\Documents\Models\DocumentSerial;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\Shift;
use Modules\Leave\Models\StaffShift;
use Modules\Leave\Models\TeacherEvaluation;

/**
 * The smaller tabs: attendance, leave, evaluations, documents & ID cards, employment history.
 *
 * Attendance has no academic_year_id column, so a session is its start..end date range; leave,
 * evaluations carry the session id. Both are read with the active-session scope switched off.
 */
final class OtherTabs
{
    // ------------------------------------------------------------------ attendance

    /**
     * @return array<string,mixed>
     */
    public static function attendance(ProfileContext $ctx, Request $request): array
    {
        $id = $ctx->staff->id;
        [$from, $to] = [$ctx->from(), $ctx->to()];

        // All time, by status.
        $all = StaffAttendance::query()->where('staff_id', $id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();

        // Per session: each day is counted in the session whose dates contain it (one query for every session).
        $perYear = DB::table('staff_attendances as sa')
            ->join('academic_years as ay', fn ($j) => $j->on('sa.date', '>=', 'ay.start_date')->on('sa.date', '<=', 'ay.end_date'))
            ->where('sa.staff_id', $id)->whereNull('sa.deleted_at')->whereNull('ay.deleted_at')
            ->selectRaw('ay.id as year_id, sa.status, COUNT(*) as n')->groupBy('ay.id', 'sa.status')->get()
            ->groupBy('year_id')->map(fn ($rows) => $rows->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());

        // The session being looked at, month by month.
        $monthRows = StaffAttendance::query()->where('staff_id', $id)
            ->when($from, fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($to, fn ($q, $d) => $q->whereDate('date', '<=', $d))
            ->selectRaw('SUBSTR(date, 1, 7) as ym, status, COUNT(*) as n')->groupBy(DB::raw('SUBSTR(date, 1, 7)'), 'status')
            ->orderBy('ym')->toBase()->get();   // plain rows: the model would turn `status` into an enum

        $scope = [];
        $months = [];
        foreach ($monthRows as $r) {
            $scope[$r->status] = ($scope[$r->status] ?? 0) + (int) $r->n;
            $months[$r->ym][$r->status] = (int) $r->n;
        }
        krsort($months);

        $list = StaffAttendance::query()->where('staff_id', $id)
            ->when($from, fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($to, fn ($q, $d) => $q->whereDate('date', '<=', $d))
            ->orderByDesc('date')->paginate(15, ['*'], 'att')->withQueryString();

        return [
            'scope' => $scope,
            'scopePercent' => self::percent($scope),
            'all' => $all,
            'allPercent' => self::percent($all),
            'perYear' => $perYear,
            'months' => $months,
            'list' => $list,
            'statuses' => AttendanceStatus::cases(),
        ];
    }

    /** Present (incl. late and half day) over working days (holidays are not working days); null when none. */
    public static function percent(array $counts): ?float
    {
        $holiday = (int) ($counts[AttendanceStatus::Holiday->value] ?? 0);
        $working = array_sum($counts) - $holiday;
        if ($working <= 0) {
            return null;
        }
        $present = (int) ($counts['P'] ?? 0) + (int) ($counts['L'] ?? 0) + (int) ($counts['F'] ?? 0);

        return round($present / $working * 100, 1);
    }

    // ------------------------------------------------------------------ leave

    public static function leave(ProfileContext $ctx, Request $request): array
    {
        $id = $ctx->staff->id;
        $scope = fn ($q) => $ctx->yearId ? $q->where('academic_year_id', $ctx->yearId) : $q;

        $byType = $scope(LeaveApplication::allYears()->where('staff_id', $id))
            ->selectRaw('leave_type_id, status, COUNT(*) as n, COALESCE(SUM(days), 0) as days')->groupBy('leave_type_id', 'status')->get();

        // Types of the session (their quota is per session); in "all years" the types the person actually used.
        $types = $ctx->yearId
            ? LeaveType::allYears()->where('academic_year_id', $ctx->yearId)->orderBy('name')->get(['id', 'name', 'days_allowed'])
            : LeaveType::allYears()->withTrashed()->whereIn('id', $byType->pluck('leave_type_id'))->orderBy('name')->get(['id', 'name', 'days_allowed']);

        $balances = $types->map(function ($t) use ($byType, $ctx) {
            $mine = $byType->where('leave_type_id', $t->id);
            $approved = (int) $mine->where('status', 'approved')->sum('days');
            $pending = (int) $mine->where('status', 'pending')->sum('days');

            return [
                'name' => $t->name,
                'allowed' => $ctx->yearId ? (int) $t->days_allowed : null,   // quotas differ by session: no single figure across them
                'used' => $approved,
                'pending' => $pending,
                'remaining' => $ctx->yearId ? max(0, (int) $t->days_allowed - $approved) : null,
            ];
        })->values();

        $list = $scope(LeaveApplication::allYears()->where('staff_id', $id))
            ->orderByDesc('from_date')->orderByDesc('id')->paginate(10, ['*'], 'lv')->withQueryString();
        $typeNames = Names::of(LeaveType::class, $list->getCollection()->pluck('leave_type_id'));

        return [
            'balances' => $balances,
            'list' => $list,
            'typeNames' => $typeNames,
            'totals' => [
                'approved' => (int) $byType->where('status', 'approved')->sum('days'),
                'pending' => (int) $byType->where('status', 'pending')->sum('days'),
                'rejected' => (int) $byType->where('status', 'rejected')->sum('days'),
            ],
        ];
    }

    // ------------------------------------------------------------------ evaluations

    public static function evaluations(ProfileContext $ctx, Request $request): array
    {
        $base = fn () => TeacherEvaluation::allYears()->where('staff_id', $ctx->staff->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $stats = $base()->selectRaw('COUNT(*) as n, AVG(total_score) as avg_score, MAX(evaluation_date) as last_date')->first();
        $list = $base()->with('evaluator:id,name')->orderByDesc('evaluation_date')->orderByDesc('id')->paginate(10, ['*'], 'ev')->withQueryString();

        return [
            'count' => (int) ($stats->n ?? 0),
            'average' => $stats && $stats->avg_score !== null ? round((float) $stats->avg_score, 2) : null,
            'last' => $stats?->last_date ? Carbon::parse($stats->last_date) : null,
            'list' => $list,
        ];
    }

    // ------------------------------------------------------------------ documents & ID cards

    public static function documents(ProfileContext $ctx, Request $request): array
    {
        $id = $ctx->staff->id;

        $log = DocumentGenerationLog::query()
            ->where('holder_type', 'staff')->whereJsonContains('holder_ids', $id)
            ->with('generatedBy:id,name')
            ->orderByDesc('generated_at')->orderByDesc('id')
            ->paginate(10, ['*'], 'doc')->withQueryString();

        $rows = $log->getCollection();
        $cards = Names::of(IdCardTemplate::class, $rows->where('document_type', DocumentGenerationLog::TYPE_ID_CARD)->pluck('template_id'));
        $certs = Names::of(CertificateTemplate::class, $rows->where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)->pluck('template_id'));

        // The printed serial of each certificate (one per generation + holder).
        $serials = Tables::has('document_serials') && $rows->isNotEmpty()
            ? DocumentSerial::query()->where('holder_type', 'staff')->where('holder_id', $id)->whereIn('generation_log_id', $rows->pluck('id'))
                ->pluck('serial_no', 'generation_log_id')
            : collect();

        // The permanent official numbers (appointment letter, experience letter ...).
        $numbers = Tables::has('document_issuances')
            ? DocumentIssuance::query()->where('holder_type', 'staff')->where('holder_id', $id)->orderByDesc('issued_at')->orderByDesc('id')->get()
            : collect();
        $numberNames = Names::of(CertificateTemplate::class, $numbers->pluck('certificate_template_id'));

        return compact('log', 'cards', 'certs', 'serials', 'numbers', 'numberNames');
    }

    // ------------------------------------------------------------------ employment history

    public static function history(ProfileContext $ctx, Request $request): array
    {
        $staff = $ctx->staff;

        $resignations = Tables::has('resignation_applications')
            ? ResignationApplication::query()->where('staff_id', $staff->id)->orderByDesc('id')->limit(20)->get()
            : collect();

        $shift = null;
        if (Tables::has('staff_shifts', 'shifts')) {
            $row = StaffShift::allYears()->where('staff_id', $staff->id)->first(['id', 'shift_id']);
            $shift = $row ? Shift::allYears()->withTrashed()->find($row->shift_id, ['id', 'name', 'start_time', 'end_time']) : null;
        }

        // What the Activity Log recorded about this staff record: joining, and every later change that matters.
        $logs = Tables::has('activity_logs')
            ? ActivityLog::query()->where('subject_type', $staff->getMorphClass())->where('subject_id', $staff->id)
                ->whereIn('action', ['staff.created', 'staff.updated'])
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(10, ['*'], 'hist')->withQueryString()
            : null;

        $changes = collect();
        if ($logs) {
            $designations = collect();
            $departments = collect();
            foreach ($logs as $log) {
                $c = (array) ($log->properties['changes'] ?? []);
                $designations = $designations->merge(array_filter([$c['designation_id'] ?? null]));
                $departments = $departments->merge(array_filter([$c['department_id'] ?? null]));
            }
            $designations = Names::of(Designation::class, $designations, 'title');
            $departments = Names::of(Department::class, $departments);

            $changes = $logs->getCollection()->map(function ($log) use ($designations, $departments) {
                $c = (array) ($log->properties['changes'] ?? []);
                $items = [];
                if (array_key_exists('designation_id', $c)) {
                    $items[] = ['key' => 'designation', 'value' => $designations[$c['designation_id']] ?? '—'];
                }
                if (array_key_exists('department_id', $c)) {
                    $items[] = ['key' => 'department', 'value' => $departments[$c['department_id']] ?? '—'];
                }
                if (array_key_exists('date_of_joining', $c)) {
                    $items[] = ['key' => 'joined', 'value' => self::day($c['date_of_joining'])];
                }
                if (array_key_exists('leaving_date', $c)) {
                    $items[] = ['key' => 'left', 'value' => self::day($c['leaving_date'])];
                }
                if (array_key_exists('is_active', $c)) {
                    $items[] = ['key' => $c['is_active'] ? 'activated' : 'deactivated', 'value' => null];
                }
                if ($log->action === 'staff.created') {
                    $items = [['key' => 'created', 'value' => null]];
                }

                return ['log' => $log, 'items' => $items];
            })->filter(fn ($r) => $r['items'] !== [])->values();

            // The page lists only the entries that changed something worth showing.
            $logs->setCollection($changes);
        }

        return [
            'resignations' => $resignations,
            'shift' => $shift,
            'logs' => $logs,
            'tenure' => self::tenure($staff),
        ];
    }

    private static function day(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        try {
            return Carbon::parse($value)->format('d M Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /** "3 y 4 m" between joining and today (or the leaving date); null without a joining date. */
    private static function tenure(Staff $staff): ?array
    {
        if (! $staff->date_of_joining) {
            return null;
        }

        $end = $staff->leaving_date && $staff->leaving_date->isPast() ? $staff->leaving_date : now();
        $diff = $staff->date_of_joining->diff($end);

        return ['years' => $diff->y, 'months' => $diff->m, 'days' => $diff->d];
    }
}
