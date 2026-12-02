<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Models\AcademicYear;

/**
 * "Carry forward": when a year is closed, what students still owe from it becomes a fee in the new year.
 *
 * A preview first (who owes what, and who has already been carried) and then one confirmed action. It is
 * safe to run more than once: students already carried are refreshed, and any whose carried balance has
 * had money collected against it are left exactly as they are.
 */
class FeeCarryForwardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:fees.masters.edit')];
    }

    public function __construct(private readonly FeeService $service) {}

    public function index(Request $request)
    {
        $years = AcademicYear::query()->orderByDesc('year')->orderByDesc('id')->get();
        $activeId = Context::academicYearId();

        $toId = $request->integer('to_year_id') ?: $activeId;
        // Default "from" is the year just before the one being carried into.
        $toYear = $years->firstWhere('id', $toId);
        $fromId = $request->integer('from_year_id')
            ?: optional($years->first(fn ($y) => $toYear && $y->id !== $toId && ($y->year < $toYear->year)))->id;

        $rows = null;
        $summary = ['students' => 0, 'total' => 0.0, 'carried' => 0];

        if ($fromId && $toId && $fromId !== $toId) {
            $dues = $this->service->carryDues($fromId);

            $carried = FeeCarryForward::allYears()
                ->where('from_year_id', $fromId)->where('academic_year_id', $toId)
                ->whereIn('student_id', array_keys($dues))->get()->keyBy('student_id');

            $collecting = FeePayment::withTrashed()
                ->whereIn('fee_assignment_id', $carried->pluck('fee_assignment_id')->filter()->all())
                ->pluck('fee_assignment_id')->flip();

            $students = Student::query()->whereIn('id', array_keys($dues))->orderBy('full_name')
                ->get(['id', 'full_name', 'admission_no', 'is_active'])->keyBy('id');

            $list = collect($dues)->map(function ($due, $studentId) use ($students, $carried, $collecting) {
                $c = $carried->get($studentId);

                return [
                    'student' => $students->get($studentId),
                    'due' => (float) $due,
                    // new = not carried yet | carried = carried, nothing collected | collecting = money already taken against it
                    'state' => ! $c ? 'new' : ($collecting->has($c->fee_assignment_id) ? 'collecting' : 'carried'),
                ];
            })->filter(fn ($r) => $r['student'])->sortBy(fn ($r) => $r['student']->full_name)->values();

            $summary = [
                'students' => $list->count(),
                'total' => (float) $list->sum('due'),
                'carried' => $list->where('state', '!=', 'new')->count(),
            ];

            $perPage = TableQuery::perPage($request);
            $page = max(1, $request->integer('page', 1));
            $rows = new LengthAwarePaginator(
                $list->forPage($page, $perPage)->values(), $list->count(), $perPage, $page,
                ['path' => $request->url(), 'query' => $request->query()],
            );
        }

        return view('fees::carry.index', [
            'years' => $years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' ('.__('fr.active').')' : '')]),
            'fromId' => $fromId,
            'toId' => $toId,
            'rows' => $rows,
            'summary' => $summary,
            'toYearTitle' => optional($toYear)->title,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'to_year_id' => ['required', 'integer', 'exists:academic_years,id', 'different:from_year_id'],
        ]);

        $count = $this->service->carryForwardUnpaid((int) $data['from_year_id'], (int) $data['to_year_id']);

        return redirect()
            ->route('fees.carry.index', ['from_year_id' => $data['from_year_id'], 'to_year_id' => $data['to_year_id']])
            ->with('status', __('fr.carried_n', ['n' => $count]));
    }
}
