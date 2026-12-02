<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\FamilyService;

/**
 * The family fee statement: every child of the student's guardian, what each of them owes (the
 * Fees ledger, summed — never recomputed), and the family total. A page, and a one-sheet print /
 * PDF of the same figures.
 *
 * It is a money document, so it needs fees.view on top of students.view.
 */
class StudentFamilyController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.view'),
            new Middleware('permission:fees.view'),
        ];
    }

    public function __construct(private readonly FamilyService $family) {}

    public function show(Student $student)
    {
        return view('academiccore::students.family', [
            'student' => $student,
            'family' => $this->family->familySummary($student),
        ]);
    }

    public function print(Request $request, Student $student)
    {
        $view = view('academiccore::students.family-print', [
            'student' => $student,
            'family' => $this->family->familySummary($student),
            'backUrl' => route('academic.students.family', $student),
            'forPdf' => false,
        ]);

        if ($request->query('format') === 'pdf') {
            return BanglaPdf::stream($view->with('forPdf', true)->render(), 'family-statement-'.($student->admission_no ?: $student->id).'.pdf');
        }

        return $view;
    }
}
