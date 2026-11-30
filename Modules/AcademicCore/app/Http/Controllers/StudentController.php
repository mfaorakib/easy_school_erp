<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentCategory;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Examination\Models\ExamResult;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\BaseGroup;

class StudentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.view', only: ['index', 'show', 'export']),
            new Middleware('permission:students.create', only: ['create', 'store']),
            new Middleware('permission:students.edit', only: ['edit', 'update']),
        ];
    }

    public function __construct(private readonly StudentAdmissionService $admission) {}

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $students = Student::with(['liveRecord.schoolClass', 'liveRecord.section', 'guardian'])
            ->where('is_active', true)
            ->when($classId || $sectionId, fn ($q) => $q->whereHas('liveRecord', function ($r) use ($classId, $sectionId) {
                $r->when($classId, fn ($rr) => $rr->where('class_id', $classId))
                    ->when($sectionId, fn ($rr) => $rr->where('section_id', $sectionId));
            }))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('academiccore::students.index', [
            'students' => $students,
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'classId' => $classId,
            'sectionId' => $sectionId,
        ]);
    }

    /** Same query (incl. class/section filter) as index(), minus pagination — every matching active student, not just the current page. */
    public function export(string $format, TableExporter $exporter, Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // chunked, NOT cursor(): cursor() streams one model at a time and so
        // cannot satisfy an eager load, which turned the with() below into a
        // lazy load per row — 135 students cost 257 queries instead of 4, and
        // it grew with the roster. chunk() keeps memory bounded (500 rows at a
        // time, and TableExporter needs the full array anyway) while letting
        // each chunk resolve its relations in one query apiece.
        $rows = [];

        Student::with(['liveRecord.schoolClass', 'liveRecord.section', 'guardian'])
            ->where('is_active', true)
            ->when($classId || $sectionId, fn ($q) => $q->whereHas('liveRecord', function ($r) use ($classId, $sectionId) {
                $r->when($classId, fn ($rr) => $rr->where('class_id', $classId))
                    ->when($sectionId, fn ($rr) => $rr->where('section_id', $sectionId));
            }))
            ->orderByDesc('id')
            ->chunk(500, function ($students) use (&$rows) {
                foreach ($students as $student) {
                    $rec = $student->liveRecord->first();

                    $rows[] = [
                        $student->admission_no,
                        $student->full_name,
                        optional(optional($rec)->schoolClass)->name,
                        optional(optional($rec)->section)->name,
                        optional($rec)->roll_no,
                        optional($student->guardian)->guardian_name,
                    ];
                }
            });

        $headers = ['Adm #', 'Name', 'Class', 'Section', 'Roll', 'Guardian'];

        return match ($format) {
            'csv' => $exporter->csv('Students', $headers, $rows),
            'excel' => $exporter->excel('Students', $headers, $rows),
            'pdf' => $exporter->pdf('Students', $headers, $rows),
            default => abort(404),
        };
    }

    /**
     * The consolidated "everything about this student" profile — admission
     * info, class/section/roll, attendance, fee ledger, and exam results for
     * a CHOSEN academic year (defaults to the currently-active one). The
     * year picker deliberately does NOT touch the system-wide active year
     * (Context::academicYearId()) — it queries explicitly via allYears() +
     * an academic_year_id filter instead, so browsing a past session here
     * can never affect what any other admin or page sees at the same time.
     */
    public function show(Request $request, Student $student)
    {
        $student->load(['guardian', 'gender']);

        $academicYears = AcademicYear::orderByDesc('start_date')->get();
        $yearId = $request->integer('year') ?: optional(AcademicYear::current())->id;
        $year = $academicYears->firstWhere('id', $yearId) ?? AcademicYear::current();

        $record = $year
            ? StudentRecord::allYears()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->with(['schoolClass', 'section'])
                ->first()
            : null;

        $attendance = $year
            ? StudentAttendance::where('student_id', $student->id)
                ->whereNull('subject_id')
                ->where('academic_year_id', $year->id)
                ->get()
            : collect();
        $attendanceSummary = $attendance->groupBy(fn ($a) => $a->status instanceof \BackedEnum ? $a->status->value : $a->status)->map->count();

        $feeAssignments = $year
            ? FeeAssignment::allYears()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->with(['master.type', 'discounts', 'payments'])
                ->get()
                ->map(fn ($a) => ['assignment' => $a, 'balance' => app(FeeService::class)->balance($a)])
            : collect();

        $examResults = $year
            ? ExamResult::allYears()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->with('exam')
                ->get()
            : collect();

        $documents = $student->documents()->with('type')->latest()->get();

        return view('academiccore::students.show', compact(
            'student', 'academicYears', 'year',
            'record', 'attendance', 'attendanceSummary',
            'feeAssignments', 'examResults', 'documents',
        ));
    }

    public function create()
    {
        return view('academiccore::students.create', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:70'],
            'last_name' => ['nullable', 'string', 'max:70'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'email' => ['nullable', 'email', 'max:120', 'unique:users,username', 'unique:users,email'],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, 'unique:users,username'],
            'admission_no' => ['nullable', 'integer', 'min:1', 'unique:students,admission_no'],
            'roll_no' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'student_category_id' => ['nullable', 'integer', 'exists:student_categories,id'],
            'student_group_id' => ['nullable', 'integer', 'exists:student_groups,id'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_mobile' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'guardian_email' => ['nullable', 'email', 'max:120'],
            'guardian_relation' => ['nullable', 'string', 'max:50'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'mother_name' => ['nullable', 'string', 'max:120'],
        ]);

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('students', 'public');
        }

        $student = $this->admission->admit($data);

        return redirect()->route('academic.students.index')
            ->with('status', "Student {$student->full_name} admitted (Admission #{$student->admission_no}).");
    }

    public function edit(Student $student)
    {
        $student->load('guardian');

        return view('academiccore::students.edit', $this->formData() + ['student' => $student]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:70'],
            'last_name' => ['nullable', 'string', 'max:70'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'email' => ['nullable', 'email', 'max:120',
                Rule::unique('users', 'username')->ignore($student->user_id),
                Rule::unique('users', 'email')->ignore($student->user_id),
            ],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, Rule::unique('users', 'username')->ignore($student->user_id)],
            'student_category_id' => ['nullable', 'integer', 'exists:student_categories,id'],
            'student_group_id' => ['nullable', 'integer', 'exists:student_groups,id'],
            'roll_no' => ['nullable', 'integer', 'min:1'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_mobile' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'guardian_email' => ['nullable', 'email', 'max:120'],
            'guardian_relation' => ['nullable', 'string', 'max:50'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'mother_name' => ['nullable', 'string', 'max:120'],
        ]);

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('students', 'public');
        }

        $this->admission->update($student, $data);

        return redirect()->route('academic.students.show', $student)
            ->with('status', "Student {$student->full_name} updated.");
    }

    private function formData(): array
    {
        $genderGroup = BaseGroup::where('slug', 'gender')->first();

        return [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'categories' => StudentCategory::orderBy('name')->get(),
            'groups' => StudentGroup::orderBy('name')->get(),
            'genders' => $genderGroup ? $genderGroup->setups()->where('is_active', true)->get() : collect(),
            'nextAdmission' => (int) Student::max('admission_no') + 1,
        ];
    }
}
