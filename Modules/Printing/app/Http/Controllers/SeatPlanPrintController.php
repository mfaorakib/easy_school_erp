<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Core\Support\TableQuery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Printing\Services\PrintService;
use Modules\Printing\Support\PrintOutput;
use Modules\Timetable\Models\Classroom;

class SeatPlanPrintController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function __construct(private readonly PrintService $service) {}

    public function index(Request $request)
    {
        $exams = Exam::active()
            ->with('type')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // Which of the listed exams already have a seat plan to print.
        $planned = ExamSeatPlan::whereIn('exam_id', $exams->pluck('id'))->pluck('exam_id')->all();

        return view('printing::seat_plan.index', compact('exams', 'planned'));
    }

    /** One room's seating chart; `?format=pdf` returns it as a file. */
    public function room(Request $request, Exam $exam, Classroom $classroom)
    {
        $data = $this->service->seatPlan($exam->id, $classroom->id);

        // A room the plan does not use still prints as an (empty) chart for that room,
        // not as a chart with no room number.
        if ($data['plan'] && $data['rooms'] === []) {
            $data['rooms'] = [['classroom' => $classroom, 'assignments' => collect()]];
        }

        return PrintOutput::respond(
            $request,
            view('printing::seat_plan.room', $data),
            'seat-plan-exam-'.$exam->id.'-room-'.$classroom->id.'.pdf',
        );
    }

    /** Every room in the plan, one page each; `?format=pdf` returns it as a file. */
    public function all(Request $request, Exam $exam)
    {
        $data = $this->service->seatPlan($exam->id);

        return PrintOutput::respond(
            $request,
            view('printing::seat_plan.all', $data),
            'seat-plan-exam-'.$exam->id.'.pdf',
        );
    }
}
