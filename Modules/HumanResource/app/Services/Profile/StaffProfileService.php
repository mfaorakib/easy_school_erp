<?php

namespace Modules\HumanResource\Services\Profile;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\TimetableEntry;

/**
 * Builds the tabbed staff / teacher profile: the shared context (which session is being looked at,
 * what the viewer may open), the KPI strip and each tab's data.
 *
 * Only the active tab's heavy queries run. The header and KPI strip are cheap aggregates, and a card is
 * added only when the viewer may see that module's data. Every number is read with the academic-year
 * scope switched off and an explicit session instead, so opening last year's profile never touches (or
 * depends on) the system-wide active year.
 */
class StaffProfileService
{
    /** @param  string  $tab  an already-validated tab key */
    public function context(Request $request, Staff $staff, string $tab): ProfileContext
    {
        $years = AcademicYear::orderByDesc('start_date')->orderByDesc('id')->get()->keyBy('id');
        $active = $years->first(fn ($y) => $y->is_active);

        $requested = $request->query('year');
        $yearId = $active?->id ?? $years->keys()->first();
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

        $ctx = new ProfileContext($staff, $tab, $years, $active, $yearId, $this->isTeaching($staff));
        $ctx->allUnsupported = $allUnsupported;
        $ctx->visibleTabs = ProfileTabs::visibleTo($request->user(), $ctx->teaching);

        return $ctx;
    }

    /** Teaching staff: a teacher login, or anyone the school has ever given a class or a subject. */
    public function isTeaching(Staff $staff): bool
    {
        if ($staff->user?->hasRole('teacher')) {
            return true;
        }

        return (Tables::has('subject_assignments') && SubjectAssignment::allYears()->where('teacher_id', $staff->id)->exists())
            || (Tables::has('timetable_entries') && TimetableEntry::allYears()->where('teacher_id', $staff->id)->exists());
    }

    /**
     * Header KPI cards.
     *
     * @return list<array{key:string,label:string,value:string,sub:?string,tone:string,icon:string,tab:?string,extra:array}>
     */
    public function kpis(ProfileContext $ctx, ?User $user): array
    {
        $cards = [];

        if ($ctx->teaching && $ctx->can('classes')) {
            $n = ClassesTab::counts($ctx);
            $cards[] = $this->card('classes', __('p11.kpi_classes'), (string) $n['classes'], __('p11.kpi_classes_sub', ['n' => $n['subjects']]), 'info', 'fa-chalkboard-user', 'classes');
            $cards[] = $this->card('periods', __('p11.kpi_periods'), (string) $n['periods'], __('p11.kpi_periods_sub'), 'info', 'fa-table-cells', 'classes');
        }

        if ($ctx->teaching && $ctx->can('teaching')) {
            $m = TeachingTab::monthKpis($ctx, $user);
            if ($m['proxy'] !== null) {
                $cards[] = $this->card('proxy', __('p11.kpi_proxy'), (string) $m['proxy'], $m['proxy_assigned'] > 0 ? __('p11.kpi_proxy_sub', ['n' => $m['proxy_assigned']]) : __('p11.this_month'), 'muted', 'fa-repeat', 'teaching', ['year' => 'all']);
            }
            if ($m['notebooks'] !== null) {
                $cards[] = $this->card('notebooks', __('p11.kpi_notebooks'), (string) $m['notebooks'], __('p11.this_month'), 'muted', 'fa-book-open', 'teaching', ['year' => 'all']);
            }
        }

        if ($ctx->can('earnings')) {
            $k = EarningsTab::kpis($ctx);

            $last = $k['last'];
            $cards[] = $this->card(
                'salary',
                __('p11.kpi_last_salary'),
                $last ? number_format((float) $last->net_pay, 2) : '—',
                $last ? $last->period.' · '.($last->status === 'paid' ? __('ui.paid') : __('ui.generated')) : __('p11.kpi_no_payslip'),
                $last ? ($last->status === 'paid' ? 'success' : 'warning') : 'muted',
                'fa-money-bill-wave',
                'earnings',
                ['year' => 'all'],
            );
            $cards[] = $this->card(
                'advance',
                __('p11.kpi_advance'),
                number_format($k['advance_out'], 2),
                $k['advance_out'] > 0 ? __('p11.kpi_advance_owed') : __('p11.kpi_advance_clear'),
                $k['advance_out'] > 0 ? 'danger' : 'success',
                'fa-hand-holding-dollar',
                'earnings',
                ['year' => 'all'],
            );
            $cards[] = $this->card(
                'extra',
                __('p11.kpi_extra'),
                number_format($k['extra_awaiting'], 2),
                __('p11.kpi_extra_sub'),
                $k['extra_awaiting'] > 0 ? 'warning' : 'muted',
                'fa-sack-dollar',
                'earnings',
                ['year' => 'all'],
            );
        }

        return $cards;
    }

    /** Data for the active tab (only its heavy queries run). */
    public function tabData(ProfileContext $ctx, Request $request): array
    {
        $user = $request->user();

        return match ($ctx->tab) {
            'classes' => ClassesTab::data($ctx, $request, $user),
            'teaching' => TeachingTab::data($ctx, $request, $user),
            'earnings' => EarningsTab::data($ctx, $request),
            'attendance' => OtherTabs::attendance($ctx, $request),
            'leave' => OtherTabs::leave($ctx, $request),
            'evaluations' => OtherTabs::evaluations($ctx, $request),
            'documents' => OtherTabs::documents($ctx, $request),
            'history' => OtherTabs::history($ctx, $request),
            default => [],
        };
    }

    private function card(string $key, string $label, string $value, ?string $sub, string $tone, string $icon, ?string $tab, array $extra = []): array
    {
        return compact('key', 'label', 'value', 'sub', 'tone', 'icon', 'tab', 'extra');
    }
}
