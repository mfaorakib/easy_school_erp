<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Services\OnlineExamService;

/**
 * Students' attempts and their marking.
 *
 * Removing an attempt (soft delete) withdraws it from the results and keeps the
 * student from sitting the exam again until it is restored; deleting it for good
 * is what lets that student sit the exam afresh.
 */
class ResultController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.view', only: ['index', 'show']),
            new Middleware('permission:online_exam.edit', only: ['mark']),
            new Middleware('permission:online_exam.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return OnlineExamAttempt::class;
    }

    protected function trashName(\Illuminate\Database\Eloquent\Model $model): string
    {
        return (string) (optional($model->student)->full_name ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $status = $request->input('status');

        $attempts = $this->scopeTrash(OnlineExamAttempt::query()->with(['student', 'exam']), $request)
            ->when($request->filled('exam_id'), fn ($q) => $q->where('online_exam_id', (int) $request->input('exam_id')))
            ->when($status === 'in_progress', fn ($q) => $q->where('status', OnlineExamAttempt::STATUS_PENDING))
            ->when($status === 'awaiting', fn ($q) => $q->where('status', OnlineExamAttempt::STATUS_SUBMITTED))
            ->when($status === 'marked', fn ($q) => $q->where('status', OnlineExamAttempt::STATUS_MARKED))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'exam.title']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // Totals per exam for the "x / y" column, one query for the page instead of one per row.
        $examTotals = OnlineExam::withTrashed()
            ->whereIn('id', $attempts->pluck('online_exam_id')->unique())
            ->withSum('questions as total_marks_sum', 'question_banks.marks')
            ->get()->keyBy('id');

        return view('onlineexam::results.index', [
            'attempts' => $attempts,
            'exams' => OnlineExam::orderByDesc('id')->get()->mapWithKeys(fn ($e) => [$e->id => $e->title])->all(),
            'examTotals' => $examTotals,
        ]);
    }

    public function show(OnlineExamAttempt $attempt)
    {
        $attempt->load(['exam', 'student', 'answers.question.options']);

        return view('onlineexam::results.show', compact('attempt'));
    }

    public function mark(Request $request, OnlineExamAttempt $attempt, OnlineExamService $service)
    {
        $request->validate([
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        foreach ($request->input('marks', []) as $answerId => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $answer = $attempt->answers()->find($answerId);

            if ($answer) {
                $service->markAnswer($answer, (float) $value, auth()->id());
            }
        }

        return redirect()->route('onlineexam.results.show', $attempt)->with('status', __('a6.marks_saved'));
    }

    public function destroy(OnlineExamAttempt $attempt)
    {
        $attempt->delete();

        return redirect()->route('onlineexam.results.index')->with('status', __('kit.trashed', ['name' => $this->trashName($attempt)]));
    }
}
