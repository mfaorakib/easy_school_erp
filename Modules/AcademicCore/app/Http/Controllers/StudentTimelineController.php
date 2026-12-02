<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentTimelineService;

/**
 * A student's timeline as its own page, and as a printable / PDF "student history" sheet.
 * (The profile embeds the same thing through the timeline partial.)
 *
 * What each event shows still follows the viewer's permissions — see StudentTimelineService.
 */
class StudentTimelineController extends Controller implements HasMiddleware
{
    /** A history sheet carries at most this many events. */
    private const PRINT_CAP = 600;

    public static function middleware(): array
    {
        return [new Middleware('permission:students.view')];
    }

    public function __construct(private readonly StudentTimelineService $timeline) {}

    public function show(Request $request, Student $student)
    {
        return view('academiccore::students.timeline', ['student' => $student]);
    }

    public function print(Request $request, Student $student)
    {
        $filters = StudentTimelineService::filtersFrom($request->query());
        $events = $this->timeline->events($student, $filters, $request->user());

        $student->loadMissing('guardian');

        $view = view('academiccore::students.timeline-print', [
            'student' => $student,
            'record' => $student->currentRecord(),
            'events' => $events->take(self::PRINT_CAP)->values(),
            'total' => $events->count(),
            'capped' => $events->count() > self::PRINT_CAP,
            'filters' => $filters,
            'yearOptions' => $this->timeline->yearOptions(),
            'backUrl' => route('academic.students.timeline', $student),
            'forPdf' => false,
        ]);

        if ($request->query('format') === 'pdf') {
            if (! app()->runningInConsole()) {
                @set_time_limit(120);
            }

            return BanglaPdf::stream($view->with('forPdf', true)->render(), 'student-history-'.($student->admission_no ?: $student->id).'.pdf');
        }

        return $view;
    }
}
