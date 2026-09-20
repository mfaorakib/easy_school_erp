<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\QuestionBank\Models\QbChapter;

class QbChapterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.edit', only: ['edit', 'update']),
            new Middleware('permission:qbank.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $classId = $request->input('class_id');
        $subjectId = $request->input('subject_id');

        $chapters = QbChapter::with(['schoolClass', 'subject'])
            ->withCount('questions')
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->orderBy('name')
            ->get();

        return view('questionbank::chapters.index', [
            'chapters'  => $chapters,
            'classes'   => SchoolClass::orderBy('name')->get(),
            'subjects'  => Subject::orderBy('name')->get(),
            'classId'   => $classId,
            'subjectId' => $subjectId,
        ]);
    }

    public function create()
    {
        return view('questionbank::chapters.form', [
            'chapter'  => new QbChapter,
            'classes'  => SchoolClass::orderBy('name')->get(),
            'subjects' => Subject::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        QbChapter::create($this->validated($request));

        return redirect()->route('qb.chapters.index')->with('status', 'Chapter added.');
    }

    public function edit(QbChapter $chapter)
    {
        return view('questionbank::chapters.form', [
            'chapter'  => $chapter,
            'classes'  => SchoolClass::orderBy('name')->get(),
            'subjects' => Subject::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, QbChapter $chapter)
    {
        $chapter->update($this->validated($request));

        return redirect()->route('qb.chapters.index')->with('status', 'Chapter updated.');
    }

    public function destroy(QbChapter $chapter)
    {
        abort_if($chapter->questions()->exists(), 422, 'Cannot delete a chapter that already has questions in it.');
        $chapter->delete();

        return redirect()->route('qb.chapters.index')->with('status', 'Chapter deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'class_id'   => ['required', 'exists:classes,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'name'       => ['required', 'string', 'max:150'],
        ]);
    }
}
