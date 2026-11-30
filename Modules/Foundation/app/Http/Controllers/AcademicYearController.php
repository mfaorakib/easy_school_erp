<?php

namespace Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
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
            new Middleware('permission:settings.manage', only: ['create', 'store', 'activate', 'copyStructure']),
        ];
    }

    public function __construct(private readonly AcademicYearService $service) {}

    public function index()
    {
        $years = AcademicYear::orderByDesc('year')->get();

        // Which sessions have been set up (have classes), so the list can offer to copy
        // the structure into the ones that have not.
        $withStructure = $years->filter(fn ($y) => $this->service->hasStructure($y->id))->pluck('id')->all();

        return view('foundation::academic_years.index', compact('years', 'withStructure'));
    }

    public function create()
    {
        $suggestedYear = (int) (AcademicYear::max('year') ?? now()->year) + 1;

        $years = AcademicYear::orderByDesc('year')->get();
        $copyFromId = optional(AcademicYear::current())->id;

        return view('foundation::academic_years.create', compact('suggestedYear', 'years', 'copyFromId'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:50'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100', 'unique:academic_years,year'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'copy_from_id' => ['nullable', 'integer', 'exists:academic_years,id'],
        ]);

        $copyFromId = $data['copy_from_id'] ?? null;
        unset($data['copy_from_id']);

        $year = $this->service->create($data, activate: false, cloneFromId: $copyFromId ? (int) $copyFromId : null);

        $note = $copyFromId
            ? ' Its classes, sections, subjects, grade scale, exam types and rooms were copied from the chosen session.'
            : ' It has no classes yet - copy the structure from another session before using it.';

        return redirect()->route('foundation.academic-years.index')
            ->with('status', "Academic year {$year->title} created.{$note} It stays inactive until you activate it.");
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

        $message = "{$academicYear->title} is now the active academic year.";

        // Switching to a session nobody set up leaves every class, subject and exam
        // screen empty - say so now rather than leave the school to find out.
        if (! $this->service->hasStructure($academicYear->id)) {
            $message .= ' It has no classes yet: copy the structure from an earlier session on this page, or add them by hand.';
        }

        return redirect()->route('foundation.academic-years.index')->with('status', $message);
    }

    /**
     * Copies classes, sections, subjects, grade scale, exam types and rooms from an
     * earlier session into this one - for a session created before copying existed,
     * or one that was created empty. Anything already there is kept, not duplicated.
     */
    public function copyStructure(Request $request, AcademicYear $academicYear)
    {
        $data = $request->validate([
            'from_year_id' => ['required', 'integer', 'exists:academic_years,id', Rule::notIn([$academicYear->id])],
        ]);

        $this->service->copyStructure((int) $data['from_year_id'], $academicYear->id);

        return redirect()->route('foundation.academic-years.index')
            ->with('status', "The structure was copied into {$academicYear->title}.");
    }
}
