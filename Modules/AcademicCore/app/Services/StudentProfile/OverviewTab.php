<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Support\Facades\DB;

/**
 * The first tab: who the student is and a compact look at the rest. Each block is shown
 * only when the viewer may open the matching tab, so the overview never leaks a module the
 * viewer has no access to — and it reuses the figures the KPI strip already computed.
 */
final class OverviewTab
{
    public static function data(ProfileContext $ctx): array
    {
        $can = fn (string $tab) => in_array($tab, $ctx->visibleTabs, true);

        $recentAttendance = $can('attendance')
            ? DB::table('student_attendances')
                ->where('student_id', $ctx->student->id)->whereNull('subject_id')->whereNull('deleted_at')
                ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
                ->orderByDesc('date')->limit(14)->get(['date', 'status'])
                ->map(fn ($r) => ['date' => substr((string) $r->date, 0, 10), 'status' => $r->status])
            : null;

        $feeYear = null;
        if ($can('fees')) {
            $rows = $ctx->isAllYears()
                ? $ctx->ledger()
                : $ctx->ledger()->filter(fn ($r) => (int) $r['assignment']->academic_year_id === $ctx->yearId);
            $feeYear = FeesTab::totals($rows);
        }

        return [
            'record' => $ctx->yearRecord,
            'today' => ($can('routine') && $ctx->isActiveYear()) ? RoutineTab::todayDetailed($ctx) : null,
            'recentAttendance' => $recentAttendance,
            'feeYear' => $feeYear,
            'results' => $can('exams') ? ExamsTab::recent($ctx) : null,
        ];
    }
}
