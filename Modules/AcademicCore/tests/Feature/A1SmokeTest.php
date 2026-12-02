<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\DocumentType;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentCategory;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Admission\Models\AdmissionApplication;
use Modules\Alumni\Models\Alumnus;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * Every index / create / show / edit page of AcademicCore, Foundation (academic years),
 * Admission and Alumni, opened as a super-admin with real rows behind them: a Blade typo
 * in any of these views is otherwise invisible until someone clicks into it.
 */
class A1SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_every_page_renders(): void
    {
        $placement = $this->classAndSection();
        $year = AcademicYear::current();
        $otherYear = AcademicYear::create(['title' => 'Later', 'year' => 2090, 'start_date' => '2090-01-01', 'end_date' => '2090-12-31', 'is_active' => false]);

        $student = app(StudentAdmissionService::class)->admit([
            'first_name' => 'Smoke', 'guardian_name' => 'Parent', 'guardian_mobile' => '01711111111',
            'current_address' => 'Dhaka', 'previous_school' => 'Old School',
        ] + $placement);
        $subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        $assignment = SubjectAssignment::create($placement + ['subject_id' => $subject->id]);
        $slot = ClassTeacherAssignment::create($placement + ['is_active' => true]);
        $category = StudentCategory::create(['name' => 'General', 'is_active' => true]);
        $group = StudentGroup::create(['name' => 'Science', 'is_active' => true]);
        $type = DocumentType::create(['name' => 'Birth certificate', 'is_active' => true]);
        $application = AdmissionApplication::create([
            'reference_no' => 'APP-'.strtoupper(Str::random(8)), 'first_name' => 'Applicant', 'status' => 'pending',
            'desired_class_id' => $placement['class_id'], 'academic_year_id' => $year->id,
        ]);
        $alumnus = Alumnus::create(['name' => 'Old Boy', 'passing_year' => 2015, 'is_active' => true]);

        $urls = [
            // Foundation
            route('foundation.academic-years.index'),
            route('foundation.academic-years.create'),
            route('foundation.academic-years.show', $year),
            route('foundation.academic-years.edit', $year),
            route('foundation.academic-years.show', $otherYear),
            route('foundation.academic-years.index', ['trashed' => 1]),
            // classes / sections / subjects
            route('academic.classes.index'), route('academic.classes.create'),
            route('academic.classes.show', $placement['class_id']), route('academic.classes.edit', $placement['class_id']),
            route('academic.sections.index'), route('academic.sections.create'),
            route('academic.sections.show', $placement['section_id']), route('academic.sections.edit', $placement['section_id']),
            route('academic.subjects.index'), route('academic.subjects.create'),
            route('academic.subjects.show', $subject), route('academic.subjects.edit', $subject),
            route('academic.student-categories.index'), route('academic.student-categories.create'),
            route('academic.student-categories.show', $category->id), route('academic.student-categories.edit', $category->id),
            route('academic.student-groups.index'), route('academic.student-groups.create'),
            route('academic.student-groups.show', $group->id), route('academic.student-groups.edit', $group->id),
            route('academic.document-types.index'), route('academic.document-types.create'),
            route('academic.document-types.show', $type), route('academic.document-types.edit', $type),
            // assignments
            route('academic.subject-assignments.index'),
            route('academic.subject-assignments.index', ['class_id' => $placement['class_id'], 'section_id' => $placement['section_id']]),
            route('academic.subject-assignments.index', ['class_id' => $placement['class_id']]),
            route('academic.subject-assignments.show', $assignment),
            route('academic.class-teachers.index'), route('academic.class-teachers.create'),
            route('academic.class-teachers.show', $slot), route('academic.class-teachers.edit', $slot),
            // students
            route('academic.students.index'),
            route('academic.students.index', ['status' => 'all', 'class_id' => $placement['class_id'], 'q' => 'Smoke']),
            route('academic.students.create'),
            route('academic.students.show', $student), route('academic.students.edit', $student),
            route('academic.students.documents.index', $student),
            route('academic.promotion.create'),
            route('academic.promotion.create', ['from_class' => $placement['class_id'], 'from_section' => $placement['section_id']]),
            route('academic.promotion.history'),
            // admission
            route('admission.admin.applications.index'),
            route('admission.admin.applications.index', ['status' => 'pending', 'trashed' => 1]),
            route('admission.admin.applications.show', $application),
            route('admission.admin.applications.edit', $application),
            route('admission.admin.settings.edit'),
            route('admission.apply'), route('admission.status'),
            // alumni
            route('alumni.index'), route('alumni.create'),
            route('alumni.show', $alumnus), route('alumni.edit', $alumnus),
        ];

        $failures = [];
        foreach ($urls as $url) {
            $status = $this->get($url)->getStatusCode();
            if ($status !== 200) {
                $failures[] = "{$url} -> {$status}";
            }
        }

        $this->assertSame([], $failures, "Pages that did not return 200:\n".implode("\n", $failures));
    }

    public function test_the_inline_form_pages_that_used_to_404_now_open(): void
    {
        $this->get('/academic/subject-assignments/create')->assertRedirect(route('academic.subject-assignments.index'));
        $this->get('/academic/class-teachers/create')->assertOk();
    }

    public function test_every_page_renders_in_bengali_and_arabic(): void
    {
        foreach (['bn', 'ar'] as $locale) {
            foreach ([route('academic.students.create'), route('academic.promotion.create'), route('admission.apply'), route('foundation.academic-years.create')] as $url) {
                $this->withSession(['locale' => $locale])->get($url)->assertOk();
            }
        }
    }
}
