<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Behaviour\Services\BehaviourService;

class ReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index', 'export']),
        ];
    }

    public function __construct(private readonly BehaviourService $service) {}

    /** Per-student behaviour point totals (route: behaviour.report.index), with filters. */
    public function index(Request $request)
    {
        $totals = $this->service->studentTotals(TableQuery::perPage($request), $this->filters($request));

        return view('behaviour::report.index', [
            'totals' => $totals,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'sections' => Section::orderBy('name')->pluck('name', 'id'),
            'types' => BehaviourType::orderBy('title')->pluck('title', 'id'),
            'filters' => $this->filters($request),
        ]);
    }

    /** CSV / Excel / PDF of the same rows the filters show (not just the current page). */
    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $headers = [__('ui.student'), __('ui.admission_no'), __('ui.class'), __('ui.section'), __('ui.roll'), __('a8.records_col'), __('a8.points_gained'), __('a8.points_lost'), __('ui.total_points')];

        $rows = $this->service->allTotals($this->filters($request))->map(function ($row) {
            $rec = $row->student?->liveRecord?->first();

            return [
                $row->student?->full_name,
                $row->student?->admission_no,
                $rec?->schoolClass?->name,
                $rec?->section?->name,
                $rec?->roll_no,
                (int) $row->cnt,
                (float) $row->gained,
                (float) $row->lost,
                (float) $row->total,
            ];
        })->all();

        return $exporter->{$format}(__('ui.behaviour_report'), $headers, $rows);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')) ?: null,
            'class_id' => $request->integer('class_id') ?: null,
            'section_id' => $request->integer('section_id') ?: null,
            'behaviour_type_id' => $request->integer('behaviour_type_id') ?: null,
            'from' => $this->date($request, 'from'),
            'to' => $this->date($request, 'to'),
        ];
    }

    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
