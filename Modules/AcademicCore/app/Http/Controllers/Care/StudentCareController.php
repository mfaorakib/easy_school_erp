<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentCareService;
use Modules\AcademicCore\Support\CareAccess;

/**
 * One student's whole care file on a page (health, contacts and pickup, meetings, activities), and the
 * "pick a student" step the global lists' Add button goes through.
 */
class StudentCareController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:studentcare.view', only: ['index']),
            new Middleware('permission:studentcare.create', only: ['choose']),
        ];
    }

    public function __construct(private readonly StudentCareService $care) {}

    public function index(Student $student)
    {
        $student->loadMissing(['liveRecord.schoolClass', 'liveRecord.section']);

        return view('academiccore::students.care.index', [
            'student' => $student,
            'summary' => $this->care->summaryFor($student),
        ]);
    }

    /** A global list has no student in mind: choose one, then land on that student's own create form. */
    public function choose(Request $request, string $kind)
    {
        abort_unless(in_array($kind, CareAccess::KINDS, true), 404);
        abort_unless(CareAccess::can('create', $kind), 403);

        if ($id = $request->integer('student_id')) {
            $student = Student::find($id);

            if ($student) {
                return redirect()->route('academic.students.care.'.$kind.'.create', array_filter(['student' => $student, 'return' => $request->input('return')]));
            }
        }

        return view('academiccore::students.care.choose', [
            'kind' => $kind,
            'return' => $request->input('return'),
            'back' => route('academic.care.'.$kind.'.index'),
        ]);
    }
}
