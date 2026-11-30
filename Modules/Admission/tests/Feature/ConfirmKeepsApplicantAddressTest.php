<?php

namespace Modules\Admission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\Admission\Models\AdmissionApplication;
use Tests\TestCase;

/**
 * Found in the browser: an applicant typed "House 5, Road 3, Dhanmondi" on the
 * public form, the school confirmed the application, and the new student's
 * profile showed no address. The confirm step handed the address to the
 * admission service, which never saved it.
 */
class ConfirmKeepsApplicantAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_address_typed_on_the_application_reaches_the_student(): void
    {
        $this->seedCore();
        $placement = $this->classAndSection();

        $this->post('/admission/apply', [
            'first_name' => 'Rafi', 'last_name' => 'Chowdhury', 'desired_class_id' => $placement['class_id'],
            'guardian_name' => 'Karim', 'guardian_mobile' => '01711223301',
            'present_address' => 'House 5, Road 3, Dhanmondi, Dhaka',
        ])->assertSessionHasNoErrors();

        $application = AdmissionApplication::sole();

        $this->actingAsRole('super-admin');
        $this->post("/admission-admin/applications/{$application->id}/confirm", ['section_id' => $placement['section_id']])
            ->assertSessionHasNoErrors();

        $this->assertSame('House 5, Road 3, Dhanmondi, Dhaka', Student::sole()->current_address);
    }
}
