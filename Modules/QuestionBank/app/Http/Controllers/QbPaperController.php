<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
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
            'classes'   => SchoolClass::orderBy('name')->get(),
            'subjects'  => Subject::orderBy('name')->get(),
            'classId'   => $classId,
            'subjectId' => $subjectId,
            'chapters'  => ($classId && $subjectId)
                ? QbChapter::where('class_id', $classId)->where('subject_id', $subjectId)->withCount('questions')->orderBy('name')->get()
                : collect(),
            'questions' => ($classId && $subjectId)
                ? QbQuestion::where('class_id', $classId)->where('subject_id', $subjectId)->where('is_approved', true)->with('chapter')->orderBy('qb_chapter_id')->get()
                : collect(),
        ]);
    }

    public function store(Request $request, PaperBuilderService $builder)
    {
        $data = $request->validate([
            'name'              => ['required', 'string', 'max:150'],
            'exam_date'         => ['nullable', 'date'],
            'class_id'          => ['required', 'exists:classes,id'],
            'subject_id'        => ['required', 'exists:subjects,id'],
            'total_marks'       => ['required', 'integer', 'min:1', 'max:1000'],
            'duration_minutes'  => ['nullable', 'integer', 'min:1', 'max:600'],
            'instructions'      => ['nullable', 'string'],
            'mode'              => ['required', 'in:manual,auto'],
        ]);

        $chapterIds = $request->input('chapter_ids', []);

        // Checked BEFORE the paper row exists: aborting afterwards left an
        // empty, unusable paper behind in the list every time someone
        // submitted auto-generation without picking a chapter.
        if ($data['mode'] !== 'manual') {
            abort_if(empty($chapterIds), 422, 'Pick at least one chapter for auto-generation.');
        }

        $paper = QbPaper::create([
            ...collect($data)->except('mode')->all(),
            'created_by' => auth()->id(),
        ]);

        if ($data['mode'] === 'manual') {
            $questionIds = collect($request->input('question_ids', []))->map(fn ($id) => (int) $id);
            foreach ($questionIds->values() as $position => $questionId) {
                $paper->questions()->attach($questionId, ['position' => $position]);
            }
        } else {
            $builder->autoGenerate($paper, $chapterIds, $request->input('auto_difficulty', 'mixed'));
        }

        return redirect()->route('qb.papers.show', $paper)->with('status', 'Paper created.');
    }

    public function show(QbPaper $paper)
    {
        return view('questionbank::papers.show', [
            'paper'     => $paper->load(['schoolClass', 'subject']),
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
            'paper'     => $paper,
            'questions' => $paper->questions()->with('options')->get(),
            'template'  => QbPaperTemplate::current(),
        ]);
    }
}
