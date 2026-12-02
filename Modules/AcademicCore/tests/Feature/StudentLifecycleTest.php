<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentCategory;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\EnrollmentService;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\BaseGroup;
use Tests\TestCase;

/**
 * QA items B-1 (date of birth), B-2 (remove / deactivate a student), B-3 (roll cap)
 * and B-4 (the walk-in admission form's missing fields and empty category dropdown).
 */
class StudentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
    }

    private function admit(string $name, array $extra = []): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $extra + $this->placement);
    }

    private function post_student(array $data)
    {
        return $this->post('/academic/students', $data + $this->placement + ['first_name' => 'Walk In']);
    }

    // ---- B-1 -------------------------------------------------------------

    public function test_an_unrealistic_date_of_birth_is_refused(): void
    {
        $this->post_student(['date_of_birth' => '1900-01-01'])->assertSessionHasErrors('date_of_birth');
        $this->post_student(['date_of_birth' => now()->subYear()->toDateString()])->assertSessionHasErrors('date_of_birth');
        $this->post_student(['date_of_birth' => now()->addDay()->toDateString()])->assertSessionHasErrors('date_of_birth');

        $this->assertSame(0, Student::count());
    }

    public function test_a_school_age_date_of_birth_is_accepted_and_editing_is_bounded_too(): void
    {
        $this->post_student(['date_of_birth' => now()->subYears(12)->toDateString()])->assertSessionHasNoErrors();
        $student = Student::firstOrFail();

        $this->put("/academic/students/{$student->id}", ['first_name' => 'Walk In', 'date_of_birth' => '1899-05-05'])
            ->assertSessionHasErrors('date_of_birth');
    }

    // ---- B-3 -------------------------------------------------------------

    public function test_a_roll_number_above_the_cap_is_refused(): void
    {
        $this->post_student(['roll_no' => 782])->assertSessionHasErrors('roll_no');
        $this->post_student(['roll_no' => 0])->assertSessionHasErrors('roll_no');
        $this->post_student(['roll_no' => EnrollmentService::MAX_ROLL])->assertSessionHasNoErrors();
    }

    public function test_the_auto_roll_never_runs_past_the_cap(): void
    {
        $this->admit('Top', ['roll_no' => EnrollmentService::MAX_ROLL]);

        $next = $this->admit('Next');

        $roll = StudentRecord::where('student_id', $next->id)->value('roll_no');
        $this->assertSame(1, (int) $roll, 'with the top roll taken, the lowest free number is used instead of 501');
    }

    // ---- B-4 -------------------------------------------------------------

    public function test_the_walk_in_form_keeps_address_religion_blood_group_birth_registration_and_previous_school(): void
    {
        $religion = BaseGroup::create(['name' => 'Religion', 'slug' => 'religion'])->setups()->create(['name' => 'Islam', 'is_active' => true, 'position' => 0]);
        $blood = BaseGroup::create(['name' => 'Blood Group', 'slug' => 'blood_group'])->setups()->create(['name' => 'O+', 'is_active' => true, 'position' => 0]);

        $this->post_student([
            'current_address' => '12 Road, Dhaka', 'permanent_address' => 'Village, Bogura',
            'religion_id' => $religion->id, 'blood_group_id' => $blood->id,
            'birth_registration_no' => '20121234567890123', 'previous_school' => 'Old Primary',
        ])->assertSessionHasNoErrors();

        $student = Student::firstOrFail();
        $this->assertSame('12 Road, Dhaka', $student->current_address);
        $this->assertSame('Village, Bogura', $student->permanent_address);
        $this->assertSame($religion->id, $student->religion_id);
        $this->assertSame($blood->id, $student->blood_group_id);
        $this->assertSame('20121234567890123', $student->birth_registration_no);
        $this->assertSame('Old Primary', $student->previous_school);

        // ...and editing the student can change them again.
        $this->put("/academic/students/{$student->id}", ['first_name' => 'Walk In', 'current_address' => 'New address', 'previous_school' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame('New address', $student->fresh()->current_address);
        $this->assertNull($student->fresh()->previous_school);
    }

    public function test_the_admission_form_lists_student_categories_and_lets_you_create_one(): void
    {
        $this->post('/academic/student-categories', ['name' => 'Freedom fighter quota'])->assertSessionHasNoErrors();
        $category = StudentCategory::firstOrFail();

        $this->get('/academic/students/create')->assertOk()->assertSee('Freedom fighter quota');

        $this->post_student(['student_category_id' => $category->id])->assertSessionHasNoErrors();
        $this->assertSame($category->id, Student::firstOrFail()->student_category_id);

        // A category some student uses cannot be deleted.
        $this->delete("/academic/student-categories/{$category->id}")->assertSessionHas('error');
        $this->assertNotNull(StudentCategory::find($category->id));

        $this->post('/academic/student-categories', ['name' => 'Freedom fighter quota'])->assertSessionHasErrors('name');
    }

    // ---- B-2 -------------------------------------------------------------

    public function test_a_mistaken_admission_can_be_deleted_restored_and_removed_for_good(): void
    {
        $student = $this->admit('Mistake');
        $userId = $student->user_id;

        $this->delete("/academic/students/{$student->id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted($student);
        $this->assertFalse((bool) \App\Models\User::find($userId)->is_active, 'a deleted student cannot sign in');

        $this->post("/academic/students/{$student->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted($student);
        $this->assertTrue((bool) \App\Models\User::find($userId)->is_active);

        $student->delete();
        $this->delete("/academic/students/{$student->id}/force")->assertSessionHas('status');
        $this->assertNull(Student::withTrashed()->find($student->id));
        $this->assertNull(\App\Models\User::withTrashed()->find($userId), 'the login goes with the student');
    }

    public function test_a_student_with_exam_results_is_deactivated_not_deleted_and_never_force_deleted(): void
    {
        $student = $this->admit('Has Results');
        $exam = Exam::create(['name' => 'Final', 'is_active' => true]);
        ExamResult::create($this->placement + [
            'exam_id' => $exam->id, 'student_id' => $student->id, 'total_marks' => 80, 'total_full_mark' => 100,
            'gpa' => 5, 'grade' => 'A+', 'is_pass' => true, 'position' => 1, 'academic_year_id' => AcademicYear::current()->id,
        ]);

        $this->delete("/academic/students/{$student->id}")->assertSessionHas('status');

        $fresh = Student::find($student->id);
        $this->assertNotNull($fresh, 'a student with results is not deleted');
        $this->assertFalse($fresh->is_active, 'it is deactivated instead');
        $this->assertFalse((bool) $fresh->user->is_active);

        // Hidden from the default (Active) list, found under Inactive, and re-activated with one click.
        $this->get('/academic/students')->assertViewHas('students', fn ($p) => $p->total() === 0);
        $this->get('/academic/students?status=inactive')->assertViewHas('students', fn ($p) => $p->total() === 1);
        $this->post("/academic/students/{$student->id}/status")->assertSessionHas('status');
        $this->assertTrue(Student::find($student->id)->is_active);

        // Even from the Trash a student with history cannot be erased: the results would cascade away.
        Student::whereKey($student->id)->update(['deleted_at' => now()]);
        $this->delete("/academic/students/{$student->id}/force")->assertSessionHas('error');
        $this->assertNotNull(Student::withTrashed()->find($student->id));
        $this->assertSame(1, ExamResult::where('student_id', $student->id)->count());
    }

    public function test_bulk_delete_skips_students_with_history_instead_of_deleting_them(): void
    {
        $clean = $this->admit('Clean');
        $busy = $this->admit('Busy');
        $exam = Exam::create(['name' => 'Final', 'is_active' => true]);
        ExamResult::create($this->placement + [
            'exam_id' => $exam->id, 'student_id' => $busy->id, 'total_marks' => 10, 'total_full_mark' => 100,
            'gpa' => 0, 'grade' => 'F', 'is_pass' => false, 'position' => 1, 'academic_year_id' => AcademicYear::current()->id,
        ]);

        $this->post('/academic/students/bulk', ['action' => 'delete', 'ids' => [$clean->id, $busy->id]])->assertSessionHas('error');

        $this->assertSoftDeleted($clean);
        $this->assertNotNull(Student::find($busy->id));
    }

    public function test_a_user_who_may_only_view_students_cannot_delete_or_deactivate_them(): void
    {
        $student = $this->admit('Protected');
        $this->actingAsRole('teacher');

        $this->delete("/academic/students/{$student->id}")->assertForbidden();
        $this->post("/academic/students/{$student->id}/status")->assertForbidden();
    }
}
