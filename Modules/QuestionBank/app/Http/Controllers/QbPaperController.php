<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\QuestionBank\Http\Requests\StoreQbPaperRequest;
use Modules\QuestionBank\Http\Requests\UpdateQbPaperRequest;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPaperTemplate;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Services\PaperBuilderService;

class QbPaperController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show', 'pdf', 'print']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.edit', only: ['edit', 'update']),
            new Middleware('permission:qbank.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QbPaper::class;
    }

    public function index(Request $request)
    {
        $papers = $this->scopeTrash(QbPaper::query()->with(['schoolClass', 'subject'])->withCount('questions'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'subject.name', 'schoolClass.name']))
            ->when($request->filled('class_id'), fn ($q) => $q->where('class_id', (int) $request->input('class_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', (int) $request->input('subject_id')))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('questionbank::papers.index', [
            'papers' => $papers,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request)
    {
        $classId = $request->input('class_id');
        $subjectId = $request->input('subject_id');

        return view('questionbank::papers.form', [
            'paper' => new QbPaper,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
            'classId' => $classId,
            'subjectId' => $subjectId,
            'chapters' => ($classId && $subjectId)
                ? QbChapter::where('class_id', $classId)->where('subject_id', $subjectId)->withCount('questions')->orderBy('name')->get()
                : collect(),
            'questions' => ($classId && $subjectId)
                ? QbQuestion::where('class_id', $classId)->where('subject_id', $subjectId)->where('is_approved', true)->with('chapter')->orderBy('qb_chapter_id')->get()
                : collect(),
        ]);
    }

    public function store(StoreQbPaperRequest $request, PaperBuilderService $builder)
    {
        // Everything is validated up front (see StoreQbPaperRequest), and the
        // builder creates the paper and its questions in ONE transaction - so
        // an auto-generation that cannot reach the total fails with a message
        // and leaves no empty or short paper behind.
        $paper = $builder->create(
            [...$request->paperAttributes(), 'created_by' => auth()->id()],
            $request->mode(),
            $request->questionIds(),
            $request->chapterIds(),
            $request->difficulty(),
        );

        return redirect()->route('qb.papers.show', $paper)->with('status', __('a6.paper_created'));
    }

    public function show(Request $request, QbPaper $paper)
    {
        return view('questionbank::papers.show', [
            'paper' => $paper->load(['schoolClass', 'subject', 'creator']),
            'questions' => $paper->questions()->paginate(TableQuery::perPage($request, 20))->withQueryString(),
            'questionCount' => $paper->questions()->reorder()->count(),
        ]);
    }

    /** QA QB-1: a paper can be edited (details and which questions it holds), not just viewed and deleted. */
    public function edit(QbPaper $paper)
    {
        $questions = QbQuestion::where('class_id', $paper->class_id)->where('subject_id', $paper->subject_id)
            ->where('is_approved', true)->with('chapter')->orderBy('qb_chapter_id')->get();

        return view('questionbank::papers.form', [
            'paper' => $paper->load(['schoolClass', 'subject']),
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
            'classId' => $paper->class_id,
            'subjectId' => $paper->subject_id,
            'chapters' => collect(),
            'questions' => $questions,
            'pickedQuestions' => $paper->questions()->pluck('qb_questions.id')->all(),
        ]);
    }

    public function update(UpdateQbPaperRequest $request, QbPaper $paper)
    {
        DB::transaction(function () use ($request, $paper) {
            $paper->update($request->paperAttributes());

            $positions = [];
            foreach (array_values($request->questionIds()) as $position => $id) {
                $positions[$id] = ['position' => $position];
            }
            $paper->questions()->sync($positions);
        });

        return redirect()->route('qb.papers.show', $paper)->with('status', __('a6.paper_updated'));
    }

    public function destroy(QbPaper $paper)
    {
        $paper->delete();

        return redirect()->route('qb.papers.index')->with('status', __('kit.trashed', ['name' => $paper->name]));
    }

    /**
     * QA QB-1: the real thing - a PDF file (the old "View PDF" button opened an HTML page).
     * The HTML print page (print()) stays for the browser's own Print / Save as PDF.
     */
    public function pdf(QbPaper $paper)
    {
        $html = $this->printView($paper)->render();

        return BanglaPdf::stream($html, 'question-paper-'.$paper->id.'.pdf');
    }

    /**
     * A print-friendly page (with a Print button): the browser shapes Bangla
     * conjuncts (যুক্তাক্ষর) correctly, which a server-side renderer may not.
     */
    public function print(QbPaper $paper)
    {
        return $this->printView($paper);
    }

    private function printView(QbPaper $paper)
    {
        $paper->load(['schoolClass', 'subject']);

        return view('questionbank::papers.print', [
            'paper' => $paper,
            'questions' => $paper->questions()->with('options')->get(),
            'template' => QbPaperTemplate::current(),
        ]);
    }
}
