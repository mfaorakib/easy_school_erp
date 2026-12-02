<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\OnlineExam\Models\QuestionBank;
use Modules\OnlineExam\Models\QuestionGroup;
use Modules\OnlineExam\Support\StillInUse;

/** The MCQ / true-false / fill-in question bank an online exam draws from. */
class QuestionBankController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.view', only: ['index', 'show']),
            new Middleware('permission:online_exam.create', only: ['create', 'store']),
            new Middleware('permission:online_exam.edit', only: ['edit', 'update']),
            new Middleware('permission:online_exam.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QuestionBank::class;
    }

    /** A question has no short name: quote the start of its text in flash messages. */
    protected function trashName(Model $model): string
    {
        return Str::limit((string) $model->getAttribute('question'), 50);
    }

    public function index(Request $request)
    {
        $questions = $this->scopeTrash(QuestionBank::query()->with(['group', 'schoolClass']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['question', 'group.title']))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('difficulty'), fn ($q) => $q->where('difficulty', $request->input('difficulty')))
            ->when($request->filled('question_group_id'), fn ($q) => $q->where('question_group_id', (int) $request->input('question_group_id')))
            ->when($request->filled('class_id'), fn ($q) => $q->where('class_id', (int) $request->input('class_id')))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('onlineexam::questions.index', [
            'questions' => $questions,
            'groups' => QuestionGroup::orderBy('title')->pluck('title', 'id'),
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(QuestionBank $question)
    {
        $question->load(['group', 'schoolClass', 'section', 'options']);

        return view('onlineexam::questions.show', compact('question'));
    }

    public function create()
    {
        return view('onlineexam::questions.form', $this->formData(new QuestionBank(['type' => 'mcq', 'difficulty' => 'medium', 'marks' => 1])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        if ($error = $this->mcqError($request, $data)) {
            return $error;
        }

        DB::transaction(function () use ($request, $data) {
            $question = new QuestionBank;
            $this->fillModel($question, $request, $data);
            $question->is_active = true;
            $question->created_by = auth()->id();
            $question->save();

            $this->syncOptions($question, $request, $data);
        });

        return redirect()->route('onlineexam.questions.index')->with('status', __('a6.question_created'));
    }

    public function edit(QuestionBank $question)
    {
        $question->load('options');

        return view('onlineexam::questions.form', $this->formData($question));
    }

    public function update(Request $request, QuestionBank $question)
    {
        $data = $this->validated($request);

        if ($error = $this->mcqError($request, $data)) {
            return $error;
        }

        DB::transaction(function () use ($request, $question, $data) {
            $this->fillModel($question, $request, $data);
            $question->is_active = $request->boolean('is_active', true);
            $question->save();

            $this->syncOptions($question, $request, $data);
        });

        return redirect()->route('onlineexam.questions.index')->with('status', __('a6.question_updated'));
    }

    public function destroy(QuestionBank $question)
    {
        if ($this->usedInLiveExam($question)) {
            return back()->with('error', __('a6.question_in_exam'));
        }

        $question->delete();

        return redirect()->route('onlineexam.questions.index')->with('status', __('kit.trashed', ['name' => $this->trashName($question)]));
    }

    /** A bulk delete keeps destroy()'s rule: a question that an exam uses cannot be removed from under it. */
    protected function bulkDelete(Model $model): void
    {
        if ($this->usedInLiveExam($model)) {
            throw new StillInUse('question is in an exam');
        }

        $model->delete();
    }

    /**
     * Deleting a question for good cascades into the exams that list it and into
     * every student's answer to it - so only a question nobody has used can go.
     */
    protected function beforeForceDelete(Model $model): void
    {
        $inExam = DB::table('online_exam_questions')->where('question_bank_id', $model->getKey())->exists();
        $answered = DB::table('online_exam_answers')->where('question_bank_id', $model->getKey())->exists();

        if ($inExam || $answered) {
            throw new StillInUse('question is used by an exam or has student answers');
        }
    }

    private function usedInLiveExam(Model $question): bool
    {
        return DB::table('online_exam_questions')
            ->join('online_exams', 'online_exams.id', '=', 'online_exam_questions.online_exam_id')
            ->whereNull('online_exams.deleted_at')
            ->where('online_exam_questions.question_bank_id', $question->getKey())
            ->exists();
    }

    private function formData(QuestionBank $question): array
    {
        return [
            'question' => $question,
            'groups' => QuestionGroup::active()->orderBy('title')->pluck('title', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'question_group_id' => ['nullable', 'exists:question_groups,id'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'type' => ['required', 'in:mcq,truefalse,fill'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            // 5,000 characters x 4 bytes stays well inside the TEXT column even in Bangla/emoji.
            'question' => ['required', 'string', 'max:5000'],
            // decimal(6,2) column: unbounded, a typo reached the database out of range (a 500).
            'marks' => ['required', 'numeric', 'min:0', 'max:100'],
            'options' => ['array', 'max:10'],
            'options.*' => ['nullable', 'string', 'max:500'],
            'is_correct' => ['array'],
            'is_correct.*' => ['nullable', 'in:0,1'],
            'correct' => ['array'],
            'correct_bool' => ['nullable', 'in:0,1', 'required_if:type,truefalse'],
            'answer_text' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /** Indexes (positions in `options`) the form marked as correct: `is_correct[i]=1`, or the old `correct[]` list. */
    private function correctIndexes(Request $request): array
    {
        $flags = collect((array) $request->input('is_correct', []))
            ->filter(fn ($v) => (string) $v === '1')->keys()->map(fn ($k) => (string) $k);

        return $flags->merge(array_map('strval', (array) $request->input('correct', [])))->unique()->values()->all();
    }

    /**
     * Validate MCQ requirements. Returns a redirect response on failure, or null when OK.
     */
    private function mcqError(Request $request, array $data)
    {
        if ($data['type'] !== 'mcq') {
            return null;
        }

        $options = array_filter($data['options'] ?? [], fn ($o) => trim((string) $o) !== '');
        $correct = array_intersect($this->correctIndexes($request), array_map('strval', array_keys($options)));

        if (count($options) < 2 || count($correct) < 1) {
            return back()->withInput()->withErrors([
                'options' => __('a6.mcq_needs_options'),
            ]);
        }

        return null;
    }

    /**
     * Fill only the model's own columns, normalized by type.
     */
    private function fillModel(QuestionBank $question, Request $request, array $data): void
    {
        $question->question_group_id = $data['question_group_id'] ?? null;
        $question->class_id = $data['class_id'] ?? null;
        $question->section_id = $data['section_id'] ?? null;
        $question->type = $data['type'];
        $question->difficulty = $data['difficulty'];
        $question->question = $data['question'];
        $question->marks = $data['marks'];

        switch ($data['type']) {
            case 'mcq':
                $question->correct_bool = null;
                $question->answer_text = null;
                break;
            case 'truefalse':
                $question->correct_bool = (bool) ((int) $request->input('correct_bool'));
                $question->answer_text = null;
                break;
            case 'fill':
                $question->correct_bool = null;
                $question->answer_text = $data['answer_text'] ?? null;
                break;
        }
    }

    private function syncOptions(QuestionBank $question, Request $request, array $data): void
    {
        $question->options()->delete();

        if ($data['type'] !== 'mcq') {
            return;
        }

        $correct = $this->correctIndexes($request);

        foreach ($data['options'] ?? [] as $i => $title) {
            if (trim((string) $title) === '') {
                continue;
            }

            $question->options()->create([
                'title' => trim((string) $title),
                'is_correct' => in_array((string) $i, $correct, true),
            ]);
        }
    }
}
