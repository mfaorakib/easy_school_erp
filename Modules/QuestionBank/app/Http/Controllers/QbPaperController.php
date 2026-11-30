<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\QuestionBank\Http\Requests\StoreQbPaperRequest;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPaperTemplate;
use Modules\QuestionBank\Models\QbQuestion;
use Modules\QuestionBank\Services\PaperBuilderService;

class QbPaperController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show', 'pdf']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('questionbank::papers.index', [
            'papers' => QbPaper::with(['schoolClass', 'subject'])->withCount('questions')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function create(Request $request)
    {
        $classId = $request->input('class_id');
        $subjectId = $request->input('subject_id');

        return view('questionbank::papers.form', [
            'classes' => SchoolClass::orderBy('name')->get(),
            'subjects' => Subject::orderBy('name')->get(),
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

        return redirect()->route('qb.papers.show', $paper)->with('status', 'Paper created.');
    }

    public function show(QbPaper $paper)
    {
        return view('questionbank::papers.show', [
            'paper' => $paper->load(['schoolClass', 'subject']),
            'questions' => $paper->questions()->with('options')->get(),
        ]);
    }

    public function destroy(QbPaper $paper)
    {
        $paper->delete();

        return redirect()->route('qb.papers.index')->with('status', 'Paper deleted.');
    }

    /**
     * A print-friendly page (with a Print button) rather than a server-
     * rendered PDF: DomPDF has no real text-shaping engine, so Bangla
     * conjuncts (যুক্তাক্ষর) render as blank boxes — see the shared
     * documents::print.layout used here, which loads a real Bangla font
     * and lets the browser's own text shaping do this correctly. "Save as
     * PDF" from the browser's print dialog covers the PDF-download need.
     */
    public function pdf(QbPaper $paper)
    {
        $paper->load(['schoolClass', 'subject']);

        return view('questionbank::papers.print', [
            'paper' => $paper,
            'questions' => $paper->questions()->with('options')->get(),
            'template' => QbPaperTemplate::current(),
        ]);
    }
}
