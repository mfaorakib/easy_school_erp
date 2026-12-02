<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Foundation\Models\AcademicYear;

/**
 * Builds the 360-degree student profile: the shared context (which session is being
 * looked at, the enrolments across sessions), the KPI strip and each tab's data.
 *
 * Every number here is read with the academic-year scope switched off and an explicit
 * academic_year_id instead, so opening last year's class never touches (or depends on)
 * the system-wide active year.
 */
class StudentProfileService
{
    /**
     * @param  string  $tab  an already-validated tab key
     */
    public function context(Request $request, Student $student, string $tab): ProfileContext
    {
        $years = AcademicYear::orderByDesc('start_date')->orderByDesc('id')->get()->keyBy('id');
        $active = $years->first(fn ($y) => $y->is_active);

        $records = StudentRecord::allYears()
            ->where('student_id', $student->id)
            ->get();

        // The enrolment that describes the student NOW: the live one (not promoted away), newest session first.
        $startOf = fn ($r) => optional($years->get($r->academic_year_id))->start_date?->timestamp ?? 0;
        $current = $records->sortByDesc($startOf)->first(fn ($r) => ! $r->is_promote) ?? $records->sortByDesc($startOf)->first();

        // Default session: the active one; when the student is not enrolled in it (graduated, or
        // not promoted yet) the newest session they were enrolled in, so the tabs are not empty.
        $default = $active?->id;
        if ($default && $records->isNotEmpty() && ! $records->contains('academic_year_id', $default)) {
            $default = $current?->academic_year_id ?? $default;
        }
        $default ??= $current?->academic_year_id ?? $years->keys()->first();

        $requested = $request->query('year');
        $yearId = $default;
        $allUnsupported = false;

        if ($requested === 'all') {
            if (ProfileTabs::supportsAll($tab)) {
                $yearId = null;
            } else {
                $allUnsupported = true;
            }
        } elseif (is_numeric($requested) && $years->has((int) $requested)) {
            $yearId = (int) $requested;
        }

        $yearRecord = $yearId ? $records->where('academic_year_id', $yearId)->sortBy([['is_promote', 'asc'], ['id', 'desc']])->first() : null;

        $ctx = new ProfileContext($student, $tab, $years, $active, $yearId, $records, $current, $yearRecord);
        $ctx->allUnsupported = $allUnsupported;
        $ctx->classNames = Lookups::classes($records->pluck('class_id'));
        $ctx->sectionNames = Lookups::sections($records->pluck('section_id'));
        $ctx->visibleTabs = ProfileTabs::visibleTo($request->user());

        return $ctx;
    }

    /**
     * Header KPI cards. Each card is added only when the viewer may see that module's data;
     * the all-time numbers do not follow the session picker.
     *
     * @return list<array{key:string,label:string,value:string,sub:?string,tone:string,icon:string,tab:?string}>
     */
    public function kpis(ProfileContext $ctx, ?User $user): array
    {
        $cards = [];
        $can = fn (string $tab) => in_array($tab, $ctx->visibleTabs, true);

        if ($can('attendance')) {
            $rollup = AttendanceTab::rollup($ctx);
            $all = AttendanceTab::percent(AttendanceTab::counts($rollup));

            $cards[] = $this->card('att_all', __('p5.kpi_att_all'), $all === null ? '—' : $all.'%', __('p5.kpi_att_all_sub'), $this->pctTone($all), 'fa-calendar-check', 'attendance', ['year' => 'all']);

            if (! $ctx->isAllYears()) {
                $yr = AttendanceTab::percent(AttendanceTab::counts($rollup, $ctx->yearId));
                $cards[] = $this->card('att_year', __('p5.kpi_att_year'), $yr === null ? '—' : $yr.'%', $ctx->yearTitle($ctx->yearId), $this->pctTone($yr), 'fa-calendar-day', 'attendance');
            }
        }

        if ($can('fees')) {
            $due = round((float) $ctx->ledger()->sum(fn ($row) => $row['balance']['due']), 2);
            $cards[] = $this->card('fee_due', __('p5.kpi_fee_due'), number_format($due, 2), __('p5.kpi_fee_due_sub'), $due > 0 ? 'danger' : 'success', 'fa-money-bill-wave', 'fees', ['year' => 'all']);
        }

        if ($can('routine')) {
            $today = RoutineTab::today($ctx);
            $cards[] = $this->card('today', __('p5.kpi_today'), (string) $today['entries']->count(), __('p5.kpi_today_sub', ['day' => __('p5.day_'.$today['day'])]), 'info', 'fa-chalkboard', 'routine');
        }

        if ($can('exams')) {
            $latest = ExamsTab::latest($ctx);
            $cards[] = $this->card(
                'exam',
                __('p5.kpi_exam'),
                $latest ? number_format((float) $latest['result']->gpa, 2) : '—',
                $latest ? $latest['exam'].' · '.($latest['result']->is_pass ? __('p5.pass') : __('p5.fail')) : __('p5.kpi_exam_none'),
                $latest ? ($latest['result']->is_pass ? 'success' : 'danger') : 'muted',
                'fa-file-signature',
                'exams',
                ['year' => 'all'],
            );
        }

        if ($can('wallet')) {
            $balance = OtherTabs::walletBalance($ctx->student);
            $cards[] = $this->card('wallet', __('p5.kpi_wallet'), $balance === null ? '—' : number_format($balance, 2), $balance === null ? __('p5.kpi_wallet_none') : null, 'muted', 'fa-wallet', 'wallet');
        }

        if ($can('library')) {
            $out = OtherTabs::booksOut($ctx->student);
            $cards[] = $this->card('books', __('p5.kpi_books'), (string) $out, null, $out > 0 ? 'warning' : 'muted', 'fa-book', 'library');
        }

        return $cards;
    }

    /** Data for the active tab (only its heavy queries run). */
    public function tabData(ProfileContext $ctx, Request $request): array
    {
        return match ($ctx->tab) {
            'overview' => OverviewTab::data($ctx),
            'attendance' => AttendanceTab::data($ctx, $request),
            'fees' => FeesTab::data($ctx, $request),
            'routine' => RoutineTab::data($ctx, $request),
            'exams' => ExamsTab::data($ctx, $request),
            'homework' => HomeworkTab::data($ctx, $request),
            'behaviour' => OtherTabs::behaviour($ctx, $request),
            'library' => OtherTabs::library($ctx, $request),
            'transport' => OtherTabs::transport($ctx, $request),
            'dormitory' => OtherTabs::dormitory($ctx, $request),
            'wallet' => OtherTabs::wallet($ctx, $request),
            'leave' => OtherTabs::leave($ctx, $request),
            'documents' => OtherTabs::documents($ctx, $request),
            'history' => OtherTabs::history($ctx, $request),
            default => [],
        };
    }

    private function card(string $key, string $label, string $value, ?string $sub, string $tone, string $icon, ?string $tab, array $extra = []): array
    {
        return compact('key', 'label', 'value', 'sub', 'tone', 'icon', 'tab', 'extra');
    }

    private function pctTone(?float $pct): string
    {
        return match (true) {
            $pct === null => 'muted',
            $pct >= 85 => 'success',
            $pct >= 70 => 'warning',
            default => 'danger',
        };
    }
}
