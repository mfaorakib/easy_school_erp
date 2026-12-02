<?php

namespace Modules\Admission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\Student;
use Modules\Admission\Models\AdmissionApplication;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\BaseGroup;
use Tests\TestCase;

/** Public application + staff review: bounded dates of birth, the extra fields, confirm, edit, translations (L-4). */
class ApplicationFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->placement = $this->classAndSection();
    }

    private function application(array $over = []): AdmissionApplication
    {
        return AdmissionApplication::create($over + [
            'reference_no' => 'APP-'.strtoupper(Str::random(8)), 'first_name' => 'Applicant', 'status' => 'pending',
            'desired_class_id' => $this->placement['class_id'], 'academic_year_id' => AcademicYear::current()->id,
        ]);
    }

    public function test_the_public_form_refuses_an_unrealistic_date_of_birth(): void
    {
        $base = ['first_name' => 'Kid', 'desired_class_id' => $this->placement['class_id']];

        $this->post('/admission/apply', $base + ['date_of_birth' => '1900-01-01'])->assertSessionHasErrors('date_of_birth');
        $this->post('/admission/apply', $base + ['date_of_birth' => now()->subMonths(6)->toDateString()])->assertSessionHasErrors('date_of_birth');
        $this->assertSame(0, AdmissionApplication::count());

        $this->post('/admission/apply', $base + ['date_of_birth' => now()->subYears(8)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, AdmissionApplication::count());
    }

    public function test_the_public_form_keeps_religion_blood_group_and_birth_registration_and_confirm_hands_them_to_the_student(): void
    {
        $religion = BaseGroup::create(['name' => 'Religion', 'slug' => 'religion'])->setups()->create(['name' => 'Islam', 'is_active' => true, 'position' => 0]);
        $blood = BaseGroup::create(['name' => 'Blood Group', 'slug' => 'blood_group'])->setups()->create(['name' => 'B+', 'is_active' => true, 'position' => 0]);

        $this->post('/admission/apply', [
            'first_name' => 'Rafi', 'desired_class_id' => $this->placement['class_id'],
            'religion_id' => $religion->id, 'blood_group_id' => $blood->id, 'birth_registration_no' => '2014111122223333',
            'previous_school' => 'Sunrise KG', 'present_address' => '5 Lake Road',
        ])->assertSessionHasNoErrors();
        $application = AdmissionApplication::firstOrFail();
        $this->assertSame($religion->id, $application->religion_id);

        $this->actingAsRole('super-admin');
        $this->post("/admission-admin/applications/{$application->id}/confirm", ['section_id' => $this->placement['section_id']])->assertSessionHasNoErrors();

        $student = Student::firstOrFail();
        $this->assertSame($religion->id, $student->religion_id);
        $this->assertSame($blood->id, $student->blood_group_id);
        $this->assertSame('2014111122223333', $student->birth_registration_no);
        $this->assertSame('Sunrise KG', $student->previous_school);
        $this->assertSame('5 Lake Road', $student->current_address);
    }

    public function test_the_review_page_tells_the_reviewer_the_student_is_being_enrolled(): void
    {
        $this->actingAsRole('super-admin');
        $application = $this->application();

        $this->get("/admission-admin/applications/{$application->id}")->assertOk()
            ->assertSee('confirm-progress', false)
            ->assertSee(__('a1.confirm_working'));
    }

    public function test_only_a_pending_application_can_be_edited_and_a_typo_can_be_fixed(): void
    {
        $this->actingAsRole('super-admin');
        $application = $this->application(['first_name' => 'Typo']);

        $this->put("/admission-admin/applications/{$application->id}", [
            'first_name' => 'Fixed', 'desired_class_id' => $this->placement['class_id'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('Fixed', $application->fresh()->first_name);

        $application->update(['status' => 'rejected']);
        $this->put("/admission-admin/applications/{$application->id}", [
            'first_name' => 'Too late', 'desired_class_id' => $this->placement['class_id'],
        ])->assertSessionHas('error');
        $this->assertSame('Fixed', $application->fresh()->first_name);
    }

    public function test_the_public_form_has_no_hard_coded_english_labels_in_bengali(): void
    {
        $html = $this->withSession(['locale' => 'bn'])->get('/admission/apply')->assertOk()->getContent();

        $this->assertStringContainsString(__('a1.pub_apply_title', [], 'bn'), $html);
        $this->assertStringContainsString(__('a1.first_name', [], 'bn'), $html);
        $this->assertStringContainsString(__('a1.birth_registration_no', [], 'bn'), $html);
        foreach (['First Name', 'Last Name', 'Date of Birth', 'Guardian Name', 'Submit Application', 'Apply for Admission'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_the_status_and_applied_pages_translate_too(): void
    {
        $application = $this->application();

        $applied = $this->withSession(['locale' => 'bn'])->get('/admission/applied/'.$application->reference_no)->assertOk()->getContent();
        $this->assertStringContainsString(__('a1.pub_applied_title', [], 'bn'), $applied);

        $this->withSession(['locale' => 'bn'])->post('/admission/status', ['reference_no' => $application->reference_no])
            ->assertOk()->assertSee(__('a1.pub_pending_review', [], 'bn'));
    }

    public function test_the_id_format_settings_still_save(): void
    {
        $this->actingAsRole('super-admin');

        $this->put('/admission-admin/settings', ['id_format' => 'STU{SEQ:6}'])->assertSessionHasNoErrors();
        $this->put('/admission-admin/settings', ['id_format' => 'no-sequence'])->assertSessionHasErrors('id_format');
    }
}
