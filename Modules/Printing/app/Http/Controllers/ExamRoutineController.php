<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Examination\Services\ExamRoutineService;
use Modules\Printing\Support\PrintOutput;

/**
 * The printable exam routine — the sheet that goes on the notice board.
 *
 * It reads through ExamRoutineService, the same source the guardian portal
 * uses, so the printed copy and the one on a parent's phone cannot disagree.
 */
class ExamRoutineController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function index()
    {
        return view('printing::routine', [
            'exams' => Exam::with('type')->latest()->get()
                ->mapWithKeys(fn ($e) => [$e->id => $e->name.($e->type?->name ? ' — '.$e->type->name : '')])->all(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function generate(Request $request, ExamRoutineService $routine)
    {
        $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'class_id' => ['required', 'exists:classes,id'],
            'section_id' => ['required', 'exists:sections,id'],
        ]);

        $data = [
            'exam' => Exam::with('type')->findOrFail($request->integer('exam_id')),
            'class' => SchoolClass::findOrFail($request->integer('class_id')),
            'section' => Section::findOrFail($request->integer('section_id')),
            'schedule' => $routine->forClass(
                $request->integer('exam_id'),
                $request->integer('class_id'),
                $request->integer('section_id'),
            ),
        ];

        // HTML is the default print path; ?format=pdf gives a file to email or
        // archive (see BanglaPdf).
        return PrintOutput::respond($request, view('printing::print.routine', compact('data')), 'exam-routine.pdf');
    }
}
