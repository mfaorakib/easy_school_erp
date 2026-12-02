<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentCategory;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Rules\RealisticBirthDate;
use Modules\AcademicCore\Services\EnrollmentService;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Foundation\Models\BaseGroup;
use Modules\Foundation\Support\GuardsRestore;
use Modules\Foundation\Support\ReferenceGuard;

class StudentController extends Controller implements HasMiddleware
{
    use GuardsRestore {
        restore as protected restoreChecked;
    }

    /** Tables holding money, results or attendance for a student: with any of these a student is deactivated, never deleted. */
    private const HISTORY = [
        'fee_assignments' => 'a1.hist_fees',
        'fee_carry_forwards' => 'a1.hist_fees',
        'student_fines' => 'a1.hist_fees',
        'stipend_awards' => 'a1.hist_fees',
        'exam_results' => 'a1.hist_results',
        'marks' => 'a1.hist_results',
        'board_registrations' => 'a1.hist_results',
        'online_exam_attempts' => 'a1.hist_results',
        'student_attendances' => 'a1.hist_attendance',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.view', only: ['index', 'show', 'export']),
            new Middleware('permission:students.create', only: ['create', 'store']),
            new Middleware('permission:students.edit', only: ['edit', 'update']),
            new Middleware('permission:students.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk', 'toggleStatus']),
        ];
    }

    public function __construct(private readonly StudentAdmissionService $admission) {}

    protected function trashModel(): string
    {
        return Student::class;
    }

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $status = in_array($request->query('status'), ['active', 'inactive', 'all'], true) ? $request->query('status') : 'active';

        $students = $this->scopeTrash(Student::query(), $request)
            ->with(['liveRecord.schoolClass', 'liveRecord.section', 'guardian'])
            ->when(! $request->boolean('trashed') && $status !== 'all', fn ($q) => $q->where('is_active', $status === 'active'))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['full_name', 'admission_no', 'unique_id', 'mobile', 'guardian.guardian_name']))
            ->when($classId || $sectionId, fn ($q) => $q->whereHas('liveRecord', function ($r) use ($classId, $sectionId) {
                $r->when($classId, fn ($rr) => $rr->where('class_id', $classId))
                    ->when($sectionId, fn ($rr) => $rr->where('section_id', $sectionId));
            }))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::students.index', [
            'students' => $students,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'status' => $status,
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
     * The 360-degree student profile: a tabbed page (overview, attendance, fees, routine,
     * exams ...) with an academic-year switcher. Built by StudentProfileController; the
     * "can only be deactivated" notice stays here because it shares historyReasons() with
     * destroy().
     */
    public function show(Request $request, Student $student)
    {
        return app(StudentProfileController::class)->show($request, $student, $this->historyReasons($student));
    }

    public function create()
    {
        return view('academiccore::students.form', $this->formData() + ['student' => new Student]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'admission_no' => ['nullable', 'integer', 'min:1', 'max:99999999', 'unique:students,admission_no'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'email' => ['nullable', 'email', 'max:120', 'unique:users,username', 'unique:users,email'],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, 'unique:users,username'],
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

        return view('academiccore::students.form', $this->formData() + ['student' => $student]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate($this->rules() + [
            'email' => ['nullable', 'email', 'max:120',
                Rule::unique('users', 'username')->ignore($student->user_id),
                Rule::unique('users', 'email')->ignore($student->user_id),
            ],
            'mobile' => ['nullable', 'string', 'max:30', new PhoneNumber, Rule::unique('users', 'username')->ignore($student->user_id)],
        ]);

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('students', 'public');
        }

        $this->admission->update($student, $data);

        return redirect()->route('academic.students.show', $student)
            ->with('status', "Student {$student->full_name} updated.");
    }

    /**
     * B-2: a mistaken admission can be removed - but never a student the school has already
     * billed, marked or taken attendance for: those records would lose their student. Such a
     * student is DEACTIVATED instead (hidden from the live roll, history intact) and can be
     * activated again from the list.
     */
    public function destroy(Student $student): RedirectResponse
    {
        if ($reasons = $this->historyReasons($student)) {
            $this->setActive($student, false);

            return back()->with('status', __('a1.student_deactivated_instead', ['name' => $student->full_name, 'why' => implode(', ', $reasons)]));
        }

        $student->delete();
        $student->user?->update(['is_active' => false]);

        return back()->with('status', __('kit.trashed', ['name' => $student->full_name]));
    }

    /** Withdraw / re-admit: flips the student (and their login) between active and inactive. */
    public function toggleStatus(Student $student): RedirectResponse
    {
        $this->setActive($student, ! $student->is_active);

        return back()->with('status', __($student->is_active ? 'a1.student_activated' : 'a1.student_deactivated', ['name' => $student->full_name]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $response = $this->restoreChecked($request, $id);

        $student = Student::find($id);
        if ($student) {
            $student->user?->update(['is_active' => (bool) $student->is_active]);
        }

        return $response;
    }

    protected function bulkDelete(Model $model): void
    {
        // A bulk delete never turns into a silent deactivation: it skips (and counts) such students.
        if ($this->historyReasons($model)) {
            $this->refuse('student has history');
        }

        $model->delete();
        $model->user?->update(['is_active' => false]);
    }

    protected function beforeForceDelete(Model $model): void
    {
        // The database cascades from a student into their enrolments, fees, marks and attendance.
        if ($this->historyReasons($model)
            || ReferenceGuard::isReferenced('student_id', $model->id, ['student_records', 'student_documents', 'student_promotions', 'admission_applications', 'alumni'])) {
            $this->refuse('student has history');
        }

        foreach ($model->documents()->withTrashed()->get() as $document) {
            $this->discardFile($document->file_path);
        }

        // Taking the login away also cascades the (history-free) student row; the kit's own forceDelete() then finds nothing left to remove.
        $model->user?->forceDelete();
    }

    /** The reasons (translated) why this student can only be deactivated, never deleted; empty when none. */
    private function historyReasons(Model $student): array
    {
        return \Modules\AcademicCore\Services\StudentProfile\StudentHistory::reasons($student->id, self::HISTORY);
    }

    private function setActive(Student $student, bool $active): void
    {
        $student->update(['is_active' => $active]);
        $student->user?->update(['is_active' => $active]);
    }

    /** Delete an uploaded file unless an admission application still points at the same path. */
    private function discardFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $shared = Schema::hasTable('admission_application_documents') && DB::table('admission_application_documents')->where('file_path', $path)->exists();

        if (! $shared) {
            PrivateFile::delete($path);
        }
    }

    /** Fields shared by the admission and edit forms. */
    private function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:70'],
            'last_name' => ['nullable', 'string', 'max:70'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'religion_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'blood_group_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today', new RealisticBirthDate],
            'birth_registration_no' => ['nullable', 'string', 'max:30'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'current_address' => ['nullable', 'string', 'max:500'],
            'permanent_address' => ['nullable', 'string', 'max:500'],
            'roll_no' => ['nullable', 'integer', 'min:1', 'max:'.EnrollmentService::MAX_ROLL],
            'student_category_id' => ['nullable', 'integer', 'exists:student_categories,id'],
            'student_group_id' => ['nullable', 'integer', 'exists:student_groups,id'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_mobile' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'guardian_email' => ['nullable', 'email', 'max:120'],
            'guardian_relation' => ['nullable', 'string', 'max:50'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'mother_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    private function formData(): array
    {
        $options = fn (string $slug) => ($g = BaseGroup::where('slug', $slug)->first())
            ? $g->setups()->where('is_active', true)->orderBy('position')->pluck('name', 'id')->all()
            : [];

        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'categories' => StudentCategory::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'groups' => StudentGroup::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'genders' => $options('gender'),
            'religions' => $options('religion'),
            'bloodGroups' => $options('blood_group'),
            'nextAdmission' => (int) Student::withTrashed()->max('admission_no') + 1,
        ];
    }
}
