<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Services\ExamDutyService;
use Modules\HumanResource\Models\Staff;

/**
 * Printable duty papers: the whole roster of an exam (one page grouped by date, to pin on the notice board)
 * and one teacher's duty slip. Both are plain HTML for the browser and, with ?format=pdf, a real PDF.
 */
class ExamDutyPrintController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view'),
        ];
    }

    public function __construct(private readonly ExamDutyService $service) {}

    public function roster(Request $request, Exam $exam)
    {
        $byDate = $this->service->rosterFor($exam);

        return $this->respond($request, 'examination::duties.roster', [
            'exam' => $exam,
            'byDate' => $byDate,
            'total' => $byDate->flatten()->count(),
            'title' => __('p8.roster_title', ['exam' => $exam->name]),
            'backUrl' => route('exam.duties.board', ['exam_id' => $exam->id]),
        ], 'duty-roster-'.$exam->id);
    }

    /** One teacher's duties, for one exam (?exam_id=) or across the session. */
    public function slip(Request $request, Staff $teacher)
    {
        $exam = $request->integer('exam_id') ? Exam::find($request->integer('exam_id')) : null;

        $duties = ExamDuty::query()->activeDuties()->with(['exam', 'classroom'])
            ->where('teacher_id', $teacher->id)
            ->when($exam, fn ($q) => $q->where('exam_id', $exam->id))
            ->orderBy('duty_date')->orderBy('start_time')->get();

        $teacher->loadMissing('designation');

        return $this->respond($request, 'examination::duties.slip', [
            'teacher' => $teacher,
            'exam' => $exam,
            'duties' => $duties,
            'title' => __('p8.slip_title', ['name' => $teacher->full_name]),
            'backUrl' => route('exam.duties.index', array_filter(['teacher_id' => $teacher->id, 'exam_id' => $exam?->id])),
        ], 'duty-slip-'.$teacher->id);
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, string $view, array $data, string $file)
    {
        if ($request->query('format') === 'pdf') {
            $html = view($view, $data + ['pdf' => true])->render();

            return response(BanglaPdf::raw($html, 'A4', 'P'), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$file.'.pdf"',
            ]);
        }

        return view($view, $data + ['pdf' => false]);
    }
}
