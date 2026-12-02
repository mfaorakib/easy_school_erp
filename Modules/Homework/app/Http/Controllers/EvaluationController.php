<?php

namespace Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Homework\Models\Homework;
use Modules\Homework\Services\HomeworkService;

class EvaluationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:homework.evaluate'),
        ];
    }

    public function __construct(private readonly HomeworkService $service) {}

    public function index(Request $request)
    {
        $homeworkId = $request->integer('homework_id') ?: null;

        $homeworks = Homework::with(['schoolClass', 'section', 'subject'])->latest('homework_date')->latest('id')->limit(300)->get();
        $homework = $homeworkId ? Homework::find($homeworkId) : null;
        $roster = $homework ? $this->service->evaluationRoster($homework) : [];

        return view('homework::evaluate.index', compact('homeworks', 'homework', 'roster'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'homework_id' => ['required', 'integer', Rule::exists('homeworks', 'id')->whereNull('deleted_at')],
            'complete' => ['array'],
            'marks' => ['array'],
            'comment' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'comment.*' => ['nullable', 'string', 'max:255'],
        ]);

        $homework = Homework::findOrFail($data['homework_id']);

        // A mark cannot exceed the homework's own maximum (when it has one).
        if ($homework->evaluation_marks !== null) {
            $over = collect((array) $request->input('marks', []))
                ->filter(fn ($m) => is_numeric($m) && (float) $m > (float) $homework->evaluation_marks)
                ->mapWithKeys(fn ($m, $studentId) => ["marks.$studentId" => __('a5.mark_over_max', ['max' => (0 + $homework->evaluation_marks)])]);

            if ($over->isNotEmpty()) {
                throw ValidationException::withMessages($over->all());
            }
        }

        $studentIds = array_unique(array_merge(
            array_keys($request->input('marks', [])),
            array_keys($request->input('comment', [])),
            array_keys($request->input('complete', [])),
        ));

        // Only students actually on this class/section's roll can be evaluated.
        $onRoll = collect($this->service->evaluationRoster($homework))->map(fn ($r) => $r['student']->id)->all();

        $rows = [];
        foreach ($studentIds as $id) {
            if (! in_array((int) $id, $onRoll, true)) {
                continue;
            }

            $rows[$id] = [
                'complete' => ! empty($request->input("complete.$id")),
                'marks' => $request->input("marks.$id"),
                'comment' => $request->input("comment.$id"),
            ];
        }

        $this->service->saveEvaluation($homework, $rows);

        return redirect()->route('homework.evaluate.index', ['homework_id' => $data['homework_id']])
            ->with('status', 'Evaluation saved.');
    }
}
