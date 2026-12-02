<?php

namespace Modules\Printing\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Examination\Models\Exam;
use Modules\Printing\Services\AdmitCardService;
use Modules\Printing\Services\PrintService;
use Modules\Printing\Support\PrintOutput;

/**
 * Exam admit cards: pick an exam, a class and section, then tick students (or take the whole
 * section) and print their cards - or download them as a PDF.
 */
class AdmitCardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function index(Request $request, AdmitCardService $cards)
    {
        $examId = $request->integer('exam_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $perSheet = $request->integer('per_sheet') === 1 ? 1 : 2;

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

        return view('printing::admit_card', compact('examId', 'classId', 'sectionId', 'perSheet', 'records') + [
            'exams' => Exam::with('type')->latest()->get()
                ->mapWithKeys(fn ($e) => [$e->id => $e->name.($e->type?->name ? ' — '.$e->type->name : '')])->all(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'info' => ($examId && $classId && $sectionId) ? $cards->readiness($examId, $classId, $sectionId) : null,
        ]);
    }

    public function generate(Request $request, AdmitCardService $cards, PrintService $print)
    {
        $request->validate([
            'exam_id' => ['required', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'holder_ids' => ['required_without:all', 'array', 'min:1', 'max:300'],
            'holder_ids.*' => ['integer'],
            'class_id' => ['required_with:all', 'nullable', 'exists:classes,id'],
            'section_id' => ['required_with:all', 'nullable', 'exists:sections,id'],
            'per_sheet' => ['nullable', 'in:1,2'],
        ]);

        // The exam list is limited to the current academic year, so an exam of another
        // year is "not found" here rather than a blank card.
        $exam = Exam::find($request->integer('exam_id'));
        if (! $exam) {
            return back()->withInput()->withErrors(['exam_id' => __('p1.admit_exam_missing')]);
        }

        $ids = $request->boolean('all')
            ? $print->sectionStudentIds($request->integer('class_id'), $request->integer('section_id'))
            : $request->input('holder_ids', []);

        $data = $cards->build($exam, $ids);

        if ($data['missing'] !== []) {
            return back()->withInput()->withErrors([
                'exam_id' => __('p1.admit_no_schedule', [
                    'class' => implode(', ', $data['missing']),
                    'exam' => $exam->name,
                ]),
            ]);
        }

        if ($data['cards'] === []) {
            return back()->withInput()->withErrors(['holder_ids' => __('p1.admit_nobody')]);
        }

        $perSheet = $request->integer('per_sheet') === 1 ? 1 : 2;
        $data['perSheet'] = $perSheet;
        $data['sheets'] = $cards->sheets($data['cards'], $perSheet);

        // HTML stays the default (a browser shapes Bengali best and "Save as PDF" is free);
        // ?format=pdf is the file to email or archive.
        return PrintOutput::respond(
            $request,
            view('printing::print.admit_card', $data),
            'admit-cards-exam-'.$exam->id.'.pdf',
        );
    }
}
