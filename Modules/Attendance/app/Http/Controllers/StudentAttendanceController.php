<?php

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Services\AttendanceService;

class StudentAttendanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:attendance.student.view', only: ['index']),
            new Middleware('permission:attendance.student.mark', only: ['store']),
        ];
    }

    public function __construct(private readonly AttendanceService $service) {}

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $date = AttendanceDate::resolve($request);

        $roster = collect();
        if ($classId && $sectionId) {
            $roster = $this->service->studentRoster($classId, $sectionId, $date);
        }

        return view('attendance::student.index', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'statuses' => AttendanceStatus::markable(),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'date' => $date,
            'roster' => $roster,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            // Attendance is a record of a day that has happened; a future
            // date used to be accepted and polluted every attendance report.
            'date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.AttendanceDate::earliest()],
            'status' => ['required', 'array', 'min:1', 'max:2000'],
            'status.*' => ['required', 'in:P,L,A,F'],
            'note' => ['array'],
            // The column is a varchar(255): a longer note died with a 500 (data too long).
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->service->saveStudentAttendance(
            $data['class_id'], $data['section_id'], $data['date'],
            $data['status'], $request->input('note', []),
        );

        // The staff sheet behaves the same way: unknown ids are skipped, and nothing valid is an error.
        if ($count === 0) {
            throw ValidationException::withMessages(['status' => __('a2.attendance_none_valid_students')]);
        }

        $skipped = count($data['status']) - $count;

        $redirect = redirect()
            ->route('attendance.student.index', ['class_id' => $data['class_id'], 'section_id' => $data['section_id'], 'date' => $data['date']])
            ->with('status', __('a2.attendance_saved_students', ['n' => $count]));

        return $skipped > 0 ? $redirect->with('error', __('a2.attendance_skipped', ['n' => $skipped])) : $redirect;
    }
}
