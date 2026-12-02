<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\QuestionBank\Http\Requests\QbQuestionRequest;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;
use Modules\QuestionBank\Support\StillInUse;

class QbQuestionController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.edit', only: ['edit', 'update', 'approve']),
            new Middleware('permission:qbank.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QbQuestion::class;
    }

    /** A question has no short name: quote the start of its text in flash messages. */
    protected function trashName(Model $model): string
    {
        return Str::limit((string) $model->getAttribute('question_text'), 50);
    }

    /** Browse: pick a chapter, see what's in it (grouped by type), filterable by approval status. */
    public function index(Request $request)
    {
        $chapterId = $request->input('qb_chapter_id');
        $type = $request->input('type');
        $status = $request->input('status'); // approved | pending

        $questions = $this->scopeTrash(QbQuestion::query()->with(['chapter', 'options']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['question_text', 'chapter.name']))
            ->when($chapterId, fn ($q) => $q->where('qb_chapter_id', $chapterId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'pending', fn ($q) => $q->where('is_approved', false))
            ->when($status === 'approved', fn ($q) => $q->where('is_approved', true))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('questionbank::questions.index', [
            'questions' => $questions,
            'chapters' => $this->chapterOptions(),
            'chapterId' => $chapterId,
        ]);
    }

    public function show(QbQuestion $question)
    {
        return view('questionbank::questions.show', [
            'question' => $question->load(['chapter', 'schoolClass', 'subject', 'options', 'creator']),
        ]);
    }

    public function create(Request $request)
    {
        return view('questionbank::questions.form', [
            'question' => new QbQuestion(['qb_chapter_id' => $request->input('qb_chapter_id'), 'type' => 'mcq', 'difficulty' => 'medium', 'marks' => 1]),
            'chapters' => $this->chapterOptions(),
        ]);
    }

    public function store(QbQuestionRequest $request)
    {
        $chapter = QbChapter::findOrFail($request->validated('qb_chapter_id'));

        DB::transaction(function () use ($request, $chapter) {
            $question = QbQuestion::create([
                ...$this->questionFields($request),
                'class_id' => $chapter->class_id,
                'subject_id' => $chapter->subject_id,
                'source' => 'manual',
                'is_approved' => true,
                'created_by' => auth()->id(),
            ]);

            $this->saveOptions($request, $question);
        });

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapter->id])->with('status', __('a6.qb_question_added'));
    }

    public function edit(QbQuestion $question)
    {
        return view('questionbank::questions.form', [
            'question' => $question->load('options'),
            'chapters' => $this->chapterOptions(),
        ]);
    }

    public function update(QbQuestionRequest $request, QbQuestion $question)
    {
        $chapter = QbChapter::findOrFail($request->validated('qb_chapter_id'));

        DB::transaction(function () use ($request, $question, $chapter) {
            $question->update([
                ...$this->questionFields($request),
                'class_id' => $chapter->class_id,
                'subject_id' => $chapter->subject_id,
            ]);
            $question->options()->delete();
            $this->saveOptions($request, $question);
        });

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapter->id])->with('status', __('a6.qb_question_updated'));
    }

    public function destroy(QbQuestion $question)
    {
        $chapterId = $question->qb_chapter_id;
        $question->delete();

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapterId])
            ->with('status', __('kit.trashed', ['name' => $this->trashName($question)]));
    }

    /**
     * Deleting a question for good cascades into the saved papers that use it - and a
     * paper that has been printed and sat must keep listing what was on it.
     */
    protected function beforeForceDelete(Model $model): void
    {
        if (DB::table('qb_paper_questions')->where('qb_question_id', $model->getKey())->exists()) {
            throw new StillInUse('question is on a saved paper');
        }
    }

    /** A teacher approving an AI-drafted question — required before it can go into a paper. */
    public function approve(QbQuestion $question)
    {
        $question->update(['is_approved' => true]);

        return back()->with('status', __('a6.qb_question_approved'));
    }

    /** "Class - Subject - Chapter" labels for the chapter dropdowns. */
    private function chapterOptions()
    {
        return QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get()
            ->mapWithKeys(fn ($c) => [$c->id => ($c->schoolClass->name ?? '').' — '.($c->subject->name ?? '').' — '.$c->name]);
    }

    /** The columns a question form fills in; the answer comes from the MCQ's correct option or the typed answer. */
    private function questionFields(QbQuestionRequest $request): array
    {
        return [
            ...$request->safe()->only(['qb_chapter_id', 'type', 'question_text', 'marks', 'difficulty']),
            'answer_text' => $request->answerText(),
        ];
    }

    private function saveOptions(QbQuestionRequest $request, QbQuestion $question): void
    {
        if ($question->type !== QbQuestion::TYPE_MCQ) {
            return;
        }

        // Blank slots were already dropped, and `correct` already re-mapped to
        // the compacted list - see QbQuestionRequest::mcqChoices().
        $choices = $request->mcqChoices();

        foreach ($choices['options'] as $position => $optionText) {
            QbQuestionOption::create([
                'qb_question_id' => $question->id,
                'option_text' => $optionText,
                'is_correct' => $position === $choices['correct'],
                'position' => $position,
            ]);
        }
    }
}
