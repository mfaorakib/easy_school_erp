<?php

namespace Modules\Printing\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\Exam;
use Modules\Printing\Services\PrintService;
use Modules\Printing\Support\PrintOutput;

class MarksheetController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function index(Request $request)
    {
        $examId = $request->integer('exam_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // A page of the section's students to tick (never everyone at once: a long class is
        // paginated, and "print the whole section" is its own button).
        $records = StudentRecord::live()
            ->with('student')
            ->when(! ($classId && $sectionId), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($classId && $sectionId, fn ($q) => $q->where('class_id', $classId)->where('section_id', $sectionId))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no']))
            ->orderBy('roll_no')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('printing::marksheet', compact('examId', 'classId', 'sectionId', 'records') + [
            'exams' => Exam::with('type')->latest()->get()->mapWithKeys(fn ($e) => [$e->id => $e->name])->all(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function generate(Request $request, PrintService $print)
    {
        $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'holder_ids' => ['required_without:all', 'array', 'min:1', 'max:300'],
            'holder_ids.*' => ['integer'],
            'class_id' => ['required_with:all', 'nullable', 'exists:classes,id'],
            'section_id' => ['required_with:all', 'nullable', 'exists:sections,id'],
        ]);

        $examId = (int) $request->exam_id;

        $ids = $request->boolean('all')
            ? $print->sectionStudentIds($request->integer('class_id'), $request->integer('section_id'))
            : $request->input('holder_ids', []);

        $sheets = collect($ids)
            ->map(fn ($sid) => $print->marksheet($examId, (int) $sid))
            ->all();

        // HTML stays the default (the browser renders Bengali best and its
        // "Save as PDF" is free); ?format=pdf produces a real file for the
        // cases a browser can't serve — emailing or archiving a marksheet.
        return PrintOutput::respond($request, view('printing::print.marksheet', compact('sheets')), 'marksheet-exam-'.$examId.'.pdf');
    }
}
