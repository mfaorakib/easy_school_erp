<?php

namespace Modules\Admission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admission\Models\AdmissionApplication;
use Tests\TestCase;

/**
 * The public application form accepted "abc" as the guardian's mobile, which
 * left the school with no way to reach the family and then copied the junk onto
 * the student record when the application was confirmed.
 */
class ApplicationPhoneTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->placement = $this->classAndSection();
    }

    /** @param array<string,mixed> $over */
    private function apply(array $over = [])
    {
        return $this->post('/admission/apply', $over + [
            'first_name' => 'Applicant', 'desired_class_id' => $this->placement['class_id'],
        ]);
    }

    public function test_a_non_numeric_guardian_mobile_is_rejected(): void
    {
        $this->apply(['guardian_mobile' => 'abc'])->assertSessionHasErrors('guardian_mobile');

        $this->assertSame(0, AdmissionApplication::count());
    }

    public function test_a_real_number_is_accepted(): void
    {
        $this->apply(['guardian_mobile' => '01712345678'])->assertSessionHasNoErrors();

        $this->assertSame(1, AdmissionApplication::count());
    }

    public function test_the_mobile_is_optional(): void
    {
        $this->apply()->assertSessionHasNoErrors();
    }
}
