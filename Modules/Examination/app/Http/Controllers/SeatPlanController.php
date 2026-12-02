<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamSeatPlan;
use Modules\Examination\Services\SeatPlanService;
use Modules\Timetable\Models\Classroom;

class SeatPlanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index', 'show']),
            new Middleware('permission:examination.create', only: ['generate']),
            new Middleware('permission:examination.delete', only: ['destroy']),
        ];
    }

    public function __construct(private readonly SeatPlanService $service) {}

    public function index(Request $request)
    {
        $exams = Exam::active()->orderBy('name')->get();
        $classrooms = Classroom::active()->orderBy('room_no')->get();
        $plans = ExamSeatPlan::with('exam')->get()->keyBy('exam_id');

        // One row per exam: whether its seat plan exists yet, with View / Delete (clear) on it.
        $examList = Exam::active()
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('examination::seat_plan.index', compact('exams', 'classrooms', 'plans', 'examList'));
    }

    public function generate(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'classroom_ids' => ['required', 'array', 'min:1'],
            // Only rooms the school still uses, each at most once: a room listed twice
            // used to hit the (plan, room) unique index and fail with a 500.
            'classroom_ids.*' => ['integer', 'distinct', Rule::exists('classrooms', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'seats_per_bench' => ['required', 'integer', 'min:1', 'max:4'],
            'mix_classes' => ['nullable'],
        ]);

        $exam = Exam::findOrFail($data['exam_id']);

        // The plan seats whoever sits the exam's schedules; with none there is nothing
        // to seat and an empty plan would just sit there looking generated.
        if (! ExamSchedule::where('exam_id', $exam->id)->exists()) {
            throw ValidationException::withMessages([
                'exam_id' => 'This exam has no schedule yet — add the subjects and classes first, then generate the seat plan.',
            ]);
        }

        $result = $this->service->generate($exam, $data['classroom_ids'], (int) $data['seats_per_bench'], $request->boolean('mix_classes'));

        if ($result['total'] === 0) {
            return redirect()->route('exam.seat_plan.show', $exam)
                ->with('error', 'No enrolled students were found in the classes this exam is scheduled for, so nobody was seated.');
        }

        $status = "Seat plan generated — {$result['seated']} of {$result['total']} students seated.";
        if ($result['unseated'] > 0) {
            $status .= " {$result['unseated']} could not be seated — add more rooms or capacity.";
        }

        return redirect()->route('exam.seat_plan.show', $exam)->with('status', $status);
    }

    public function show(Exam $exam)
    {
        $plan = ExamSeatPlan::where('exam_id', $exam->id)->with('rooms.classroom')->first();

        $rooms = [];
        if ($plan) {
            foreach ($plan->rooms as $planRoom) {
                $rooms[] = [
                    'classroom' => $planRoom->classroom,
                    'assignments' => $this->service->assignmentsForRoom($plan, $planRoom->classroom_id),
                ];
            }
        }

        return view('examination::seat_plan.show', compact('exam', 'plan', 'rooms'));
    }

    public function destroy(Exam $exam)
    {
        // Removed for good, together with its rooms and seats. A soft delete left the
        // plan's row (and its unique exam_id) behind, so generating the plan again
        // after clearing it failed with a 500.
        DB::transaction(function () use ($exam) {
            ExamSeatPlan::withTrashed()->where('exam_id', $exam->id)->get()->each(function (ExamSeatPlan $plan) {
                $plan->assignments()->delete();
                $plan->rooms()->delete();
                $plan->forceDelete();
            });
        });

        return redirect()->route('exam.seat_plan.index')->with('status', 'Seat plan cleared.');
    }
}
