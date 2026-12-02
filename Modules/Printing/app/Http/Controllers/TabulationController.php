<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Printing\Services\PrintService;
use Modules\Printing\Support\PrintOutput;

class TabulationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:printing.use'),
        ];
    }

    public function index()
    {
        return view('printing::tabulation', [
            'exams' => Exam::with('type')->latest()->get()
                ->mapWithKeys(fn ($e) => [$e->id => $e->name.($e->type?->name ? ' — '.$e->type->name : '')])->all(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function generate(Request $request, PrintService $print)
    {
        $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'class_id' => ['required', 'exists:classes,id'],
            'section_id' => ['required', 'exists:sections,id'],
        ]);

        $data = $print->tabulation(
            (int) $request->exam_id,
            (int) $request->class_id,
            (int) $request->section_id
        );

        // HTML stays the default print path; ?format=pdf yields a real file for
        // emailing or archiving (see BanglaPdf). The grid is wide, so the file is landscape.
        return PrintOutput::respond($request, view('printing::print.tabulation', compact('data')), 'tabulation.pdf', 'L');
    }
}
