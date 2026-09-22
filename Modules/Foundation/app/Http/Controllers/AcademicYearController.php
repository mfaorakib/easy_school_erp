<?php

namespace Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Services\AcademicYearService;

/**
 * Academic Year setup screen. Creating a year here never touches the
 * currently-active one — AcademicYearService::create() is called with
 * activate=false so a school can prepare next year's row (and use it
 * as the promotion "To Year") well before it's actually time to switch
 * over. Activation is a separate, explicit action.
 */
class AcademicYearController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['index']),
            new Middleware('permission:settings.manage', only: ['create', 'store', 'activate']),
        ];
    }

    public function __construct(private readonly AcademicYearService $service) {}

    public function index()
    {
        $years = AcademicYear::orderByDesc('year')->get();

        return view('foundation::academic_years.index', compact('years'));
    }

    public function create()
    {
        $suggestedYear = (int) (AcademicYear::max('year') ?? now()->year) + 1;

        return view('foundation::academic_years.create', compact('suggestedYear'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'      => ['required', 'string', 'max:50'],
            'year'       => ['required', 'integer', 'min:2000', 'max:2100', 'unique:academic_years,year'],
            'start_date' => ['required', 'date'],
            'end_date'   => ['required', 'date', 'after:start_date'],
        ]);

        $year = $this->service->create($data, activate: false);

        return redirect()->route('foundation.academic-years.index')
            ->with('status', "Academic year {$year->title} created. It stays inactive until you activate it.");
    }

    /**
     * Switches the whole school over to this year — every year-scoped screen
     * (classes, attendance, exams, fees, …) starts reading/writing here
     * immediately for every user, so this is a deliberate, separate step
     * from creating the row.
     */
    public function activate(AcademicYear $academicYear)
    {
        $this->service->activate($academicYear->id);

        return redirect()->route('foundation.academic-years.index')
            ->with('status', "{$academicYear->title} is now the active academic year.");
    }
}
