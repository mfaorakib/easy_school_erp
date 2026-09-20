<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Printing\Services\PrintService;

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
            'exams'    => Exam::with('type')->latest()->get(),
            'classes'  => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
        ]);
    }

    public function generate(Request $request, PrintService $print)
    {
        $request->validate([
            'exam_id'    => ['required', 'exists:exams,id'],
            'class_id'   => ['required', 'exists:classes,id'],
            'section_id' => ['required', 'exists:sections,id'],
        ]);

        $data = $print->tabulation(
            (int) $request->exam_id,
            (int) $request->class_id,
            (int) $request->section_id
        );

        $rendered = view('printing::print.tabulation', compact('data'));

        // HTML stays the default print path; ?format=pdf yields a real
        // file for emailing or archiving (see BanglaPdf).
        if ($request->get('format') === 'pdf') {
            return BanglaPdf::stream($rendered->render(), 'tabulation.pdf', 'A4', 'L');
        }

        return $rendered;
    }
}
