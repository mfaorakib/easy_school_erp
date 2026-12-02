<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentRiskService;
use Modules\AcademicCore\Support\RiskSettings;

/**
 * Early warning: the school-wide "at risk" list (filter, search, export, print / PDF) and the
 * thresholds behind the flags.
 *
 * Anyone who may see students may see the list; the two money flags (fee due / overdue) are
 * computed only for a viewer who may also see fees, so the page never discloses a balance to
 * someone the Fees screens would turn away. Changing the thresholds is a settings action.
 */
class StudentRiskController extends Controller implements HasMiddleware
{
    /** The most rows a print / PDF / export carries — one page of a school, not an unbounded dump. */
    private const EXPORT_CAP = 2000;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.view', only: ['index', 'print', 'export']),
            new Middleware('permission:settings.view', only: ['settings']),
            new Middleware('permission:settings.manage', only: ['updateSettings', 'resetSettings']),
        ];
    }

    public function __construct(private readonly StudentRiskService $risk) {}

    public function index(Request $request)
    {
        $report = $this->report($request);
        $perPage = TableQuery::perPage($request);
        $page = Paginator::resolveCurrentPage();

        $rows = new LengthAwarePaginator(
            collect($report['rows'])->forPage($page, $perPage)->values(),
            count($report['rows']),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
        $rows->withQueryString();

        return view('academiccore::risk.index', [
            'rows' => $rows,
            'students' => $this->studentsFor($rows->getCollection()->pluck('id')->all()),
            'counts' => $report['counts'],
            'filters' => $this->filters($request),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'flagOptions' => $this->flagOptions(),
            'severityOptions' => $this->severityOptions(),
            'feesHidden' => ! $this->includeFees($request),
            'thresholds' => $this->risk->thresholds(),
        ]);
    }

    /** The same list as the page, without paging, as a print sheet or (?format=pdf) a PDF. */
    public function print(Request $request)
    {
        $report = $this->report($request);
        $rows = collect($report['rows'])->take(self::EXPORT_CAP)->values();

        $view = view('academiccore::risk.print', [
            'rows' => $rows,
            'students' => $this->studentsFor($rows->pluck('id')->all()),
            'counts' => $report['counts'],
            'total' => count($report['rows']),
            'capped' => count($report['rows']) > self::EXPORT_CAP,
            'filters' => $this->filters($request),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'feesHidden' => ! $this->includeFees($request),
            'backUrl' => route('academic.risk.index', $request->query()),
            'forPdf' => false,
        ]);

        if ($request->query('format') === 'pdf') {
            if (! app()->runningInConsole()) {
                @set_time_limit(120);
            }

            return BanglaPdf::stream($view->with('forPdf', true)->render(), 'at-risk-students-'.now()->format('Ymd').'.pdf', 'A4', 'L');
        }

        return $view;
    }

    public function export(string $format, Request $request, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $report = $this->report($request);
        $rows = collect($report['rows'])->take(self::EXPORT_CAP)->values();
        $students = $this->studentsFor($rows->pluck('id')->all());

        $headers = [
            __('kit.sl'), __('a1.adm_no'), __('ui.student'), __('ui.class'), __('ui.section'), __('ui.roll'),
            __('p10.col_severity'), __('p10.col_flags'), __('p10.col_details'),
        ];
        $body = [];
        foreach ($rows as $i => $row) {
            $student = $students->get($row['id']);
            $record = $student?->liveRecord->first();
            $body[] = [
                $i + 1,
                $student?->admission_no,
                $row['name'],
                $record?->schoolClass?->name,
                $record?->section?->name,
                $record?->roll_no,
                __('p10.severity_'.$row['top']),
                collect($row['flags'])->pluck('label')->implode(', '),
                collect($row['flags'])->map(fn ($f) => $f['label'].': '.$f['detail'])->implode(' | '),
            ];
        }

        $title = __('p10.at_risk_title');

        return match ($format) {
            'csv' => $exporter->csv($title, $headers, $body),
            'excel' => $exporter->excel($title, $headers, $body),
            'pdf' => $exporter->pdf($title, $headers, $body),
        };
    }

    // ------------------------------------------------------------------ thresholds

    public function settings(RiskSettings $settings)
    {
        return view('academiccore::risk.settings', ['values' => $settings->all(), 'defaults' => RiskSettings::DEFAULTS]);
    }

    public function updateSettings(Request $request, RiskSettings $settings)
    {
        $settings->save($request->validate(RiskSettings::rules(), [
            'attendance_critical_below.lte' => __('p10.err_critical_lower'),
            'attendance_min_days.lte' => __('p10.err_min_days'),
            'absent_streak_critical.gte' => __('p10.err_critical_higher'),
            'fee_due_critical_above.gte' => __('p10.err_critical_higher'),
            'fee_overdue_critical_days.gte' => __('p10.err_critical_higher'),
            'failed_subjects_critical.gte' => __('p10.err_critical_higher'),
            'behaviour_critical_points.gte' => __('p10.err_critical_higher'),
        ]));

        return redirect()->route('academic.risk.settings')->with('status', __('p10.settings_saved'));
    }

    public function resetSettings(RiskSettings $settings)
    {
        $settings->reset();

        return redirect()->route('academic.risk.settings')->with('status', __('p10.settings_reset'));
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{rows:list<array>,counts:array} */
    private function report(Request $request): array
    {
        return $this->risk->report($this->filters($request), $this->includeFees($request));
    }

    /** @return array{class_id:?int,section_id:?int,q:string,flag:?string,severity:?string} */
    private function filters(Request $request): array
    {
        $q = $request->query('q');

        return [
            'class_id' => $request->integer('class_id') ?: null,
            'section_id' => $request->integer('section_id') ?: null,
            'q' => is_string($q) ? trim($q) : '',
            'flag' => is_string($request->query('flag')) ? $request->query('flag') : null,
            'severity' => is_string($request->query('severity')) ? $request->query('severity') : null,
        ];
    }

    /** Money flags need fees.view — without it they are neither computed nor listed. */
    private function includeFees(Request $request): bool
    {
        return (bool) $request->user()?->can('fees.view');
    }

    /** @return array<string,string> */
    private function flagOptions(): array
    {
        $out = [];
        foreach (StudentRiskService::CODES as $code) {
            $out[$code] = __('p10.flag_'.$code);
        }

        return $out;
    }

    /** @return array<string,string> */
    private function severityOptions(): array
    {
        return ['critical' => __('p10.severity_critical'), 'warning' => __('p10.severity_warning'), 'info' => __('p10.severity_info')];
    }

    /**
     * The students of a page, with their class / section / guardian, keyed by id.
     *
     * @param  array<int>  $ids
     * @return Collection<int,Student>
     */
    private function studentsFor(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $out = collect();
        foreach (array_chunk($ids, 500) as $chunk) {
            $out = $out->concat(Student::query()->whereIn('id', $chunk)->with(['liveRecord.schoolClass', 'liveRecord.section', 'guardian'])->get());
        }

        return $out->keyBy('id');
    }
}
