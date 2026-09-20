<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Models\QbQuestionOption;

class QbQuestionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.edit', only: ['edit', 'update', 'approve']),
            new Middleware('permission:qbank.delete', only: ['destroy']),
        ];
    }

    /** Browse: pick a chapter, see what's in it (grouped by type), filterable by approval status. */
    public function index(Request $request)
    {
        $chapterId = $request->input('qb_chapter_id');
        $type = $request->input('type');
        $status = $request->input('status'); // approved | pending

        $questions = QbQuestion::with(['chapter', 'options'])
            ->when($chapterId, fn ($q) => $q->where('qb_chapter_id', $chapterId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'pending', fn ($q) => $q->where('is_approved', false))
            ->when($status === 'approved', fn ($q) => $q->where('is_approved', true))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('questionbank::questions.index', [
            'questions' => $questions,
            'chapters'  => QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get(),
            'chapterId' => $chapterId,
            'type'      => $type,
            'status'    => $status,
        ]);
    }

    public function create(Request $request)
    {
        return view('questionbank::questions.form', [
            'question' => new QbQuestion(['qb_chapter_id' => $request->input('qb_chapter_id')]),
            'chapters' => QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $chapter = QbChapter::findOrFail($data['qb_chapter_id']);
        $data['answer_text'] = $this->resolveAnswerText($request, $data);

        $question = QbQuestion::create([
            ...$data,
            'class_id'    => $chapter->class_id,
            'subject_id'  => $chapter->subject_id,
            'source'      => 'manual',
            'is_approved' => true,
            'created_by'  => auth()->id(),
        ]);

        $this->saveOptions($request, $question);

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapter->id])->with('status', 'Question added.');
    }

    public function edit(QbQuestion $question)
    {
        return view('questionbank::questions.form', [
            'question' => $question->load('options'),
            'chapters' => QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, QbQuestion $question)
    {
        $data = $this->validated($request);
        $chapter = QbChapter::findOrFail($data['qb_chapter_id']);
        $data['answer_text'] = $this->resolveAnswerText($request, $data);

        $question->update([...$data, 'class_id' => $chapter->class_id, 'subject_id' => $chapter->subject_id]);
        $question->options()->delete();
        $this->saveOptions($request, $question);

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapter->id])->with('status', 'Question updated.');
    }

    public function destroy(QbQuestion $question)
    {
        $chapterId = $question->qb_chapter_id;
        $question->delete();

        return redirect()->route('qb.questions.index', ['qb_chapter_id' => $chapterId])->with('status', 'Question deleted.');
    }

    /** A teacher approving an AI-drafted question — required before it can go into a paper. */
    public function approve(QbQuestion $question)
    {
        $question->update(['is_approved' => true]);

        return back()->with('status', 'Question approved.');
    }

    private function saveOptions(Request $request, QbQuestion $question): void
    {
        if ($question->type !== QbQuestion::TYPE_MCQ) {
            return;
        }

        $options = $request->input('options', []);
        $correctIndex = (int) $request->input('correct_option_index');

        foreach (array_values($options) as $i => $optionText) {
            if (trim((string) $optionText) === '') {
                continue;
            }
            QbQuestionOption::create([
                'qb_question_id' => $question->id,
                'option_text'    => $optionText,
                'is_correct'     => $i === $correctIndex,
                'position'       => $i,
            ]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'qb_chapter_id' => ['required', 'exists:qb_chapters,id'],
            'type'          => ['required', 'in:mcq,true_false,theory'],
            'question_text' => ['required', 'string'],
            'marks'         => ['required', 'integer', 'min:1', 'max:100'],
            'difficulty'    => ['required', 'in:easy,medium,hard'],
        ]);

        // The answer is always mandatory, but WHERE it comes from depends on
        // the type — an MCQ's answer is "whichever option is marked
        // correct", not a separately-typed field.
        match ($data['type']) {
            QbQuestion::TYPE_MCQ => $request->validate([
                'options'              => ['required', 'array', 'min:2'],
                'options.*'            => ['required', 'string', 'max:255'],
                'correct_option_index' => ['required', 'integer', 'min:0'],
            ]),
            QbQuestion::TYPE_TRUE_FALSE => $request->validate([
                'answer_text' => ['required', 'in:true,false'],
            ]),
            QbQuestion::TYPE_THEORY => $request->validate([
                'answer_text' => ['required', 'string'],
            ]),
        };

        return $data;
    }

    private function resolveAnswerText(Request $request, array $data): string
    {
        if ($data['type'] !== QbQuestion::TYPE_MCQ) {
            return (string) $request->input('answer_text');
        }

        $options = $request->input('options', []);
        $correctIndex = (int) $request->input('correct_option_index');

        return (string) ($options[$correctIndex] ?? '');
    }
}
