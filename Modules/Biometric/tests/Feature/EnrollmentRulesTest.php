<?php

namespace Modules\Biometric\Tests\Feature;

use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Tests\BiometricTestCase;

/**
 * biometric_enrollments has two unique keys - (device, device user id) and
 * (device, person) - and mapping the same thing twice used to trip one of them
 * and surface as a raw SQL error.
 */
class EnrollmentRulesTest extends BiometricTestCase
{
    private function student(string $name): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->classAndSection());
    }

    private function map(array $overrides = []): array
    {
        return $overrides + ['biometric_device_id' => $this->device()->id, 'device_user_id' => '101', 'enrollable_type' => 'student', 'enrollable_id' => 1];
    }

    public function test_a_student_and_a_staff_member_can_be_mapped(): void
    {
        $device = $this->device();
        $student = $this->student('Rahim');
        $staff = $this->staffMember();

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '1', 'enrollable_id' => $student->id]))
            ->assertSessionHasNoErrors()->assertRedirect(route('biometric.enrollments.index'));
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '2', 'enrollable_type' => 'staff', 'enrollable_id' => $staff->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, BiometricEnrollment::count());
    }

    public function test_the_same_device_user_id_cannot_be_mapped_twice_on_a_device(): void
    {
        $device = $this->device();
        $first = $this->student('Rahim');
        $second = $this->student('Karim');
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'enrollable_id' => $first->id]));

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'enrollable_id' => $second->id]))
            ->assertSessionHasErrors('device_user_id');

        $this->assertStringContainsString($first->full_name, session('errors')->first('device_user_id'));
        $this->assertSame(1, BiometricEnrollment::count());
    }

    public function test_the_same_device_user_id_may_exist_on_another_device(): void
    {
        $student = $this->student('Rahim');
        $other = $this->student('Karim');
        $a = $this->device(['name' => 'Gate A']);
        $b = $this->device(['name' => 'Gate B']);

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $a->id, 'enrollable_id' => $student->id]))->assertSessionHasNoErrors();
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $b->id, 'enrollable_id' => $other->id]))->assertSessionHasNoErrors();

        $this->assertSame(2, BiometricEnrollment::count());
    }

    public function test_one_person_cannot_hold_two_device_user_ids_on_one_device(): void
    {
        $device = $this->device();
        $student = $this->student('Rahim');
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '101', 'enrollable_id' => $student->id]));

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '202', 'enrollable_id' => $student->id]))
            ->assertSessionHasErrors('enrollable_id');

        $this->assertStringContainsString('"101"', session('errors')->first('enrollable_id'));
        $this->assertSame(1, BiometricEnrollment::count());
    }

    public function test_a_clash_on_both_keys_reports_both(): void
    {
        $device = $this->device();
        $student = $this->student('Rahim');
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'enrollable_id' => $student->id]));

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'enrollable_id' => $student->id]))
            ->assertSessionHasErrors(['device_user_id', 'enrollable_id']);
    }

    public function test_a_student_and_a_staff_member_with_the_same_numeric_id_are_different_people(): void
    {
        $device = $this->device();
        $staff = $this->staffMember();
        $student = $this->student('Rahim');
        $this->assertTrue($student->id > 0 && $staff->id > 0);

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '1', 'enrollable_type' => 'staff', 'enrollable_id' => $staff->id]))->assertSessionHasNoErrors();
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => $device->id, 'device_user_id' => '2', 'enrollable_type' => 'student', 'enrollable_id' => $student->id]))->assertSessionHasNoErrors();

        $this->assertSame(2, BiometricEnrollment::count());
    }

    public function test_a_person_that_does_not_exist_is_a_validation_error_not_a_404(): void
    {
        $this->post('/biometric/enrollments', $this->map(['enrollable_id' => 987654]))->assertSessionHasErrors('enrollable_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_type' => 'staff', 'enrollable_id' => 987654]))->assertSessionHasErrors('enrollable_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_id' => '99999999999999999999']))->assertSessionHasErrors('enrollable_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_id' => 'abc']))->assertSessionHasErrors('enrollable_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_id' => 0]))->assertSessionHasErrors('enrollable_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_id' => [1]]))->assertSessionHasErrors('enrollable_id');

        $this->assertSame(0, BiometricEnrollment::count());
    }

    public function test_a_bad_device_type_or_user_id_is_a_validation_error(): void
    {
        $student = $this->student('Rahim');

        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => 987654, 'enrollable_id' => $student->id]))->assertSessionHasErrors('biometric_device_id');
        $this->post('/biometric/enrollments', $this->map(['biometric_device_id' => '99999999999999999999', 'enrollable_id' => $student->id]))->assertSessionHasErrors('biometric_device_id');
        $this->post('/biometric/enrollments', $this->map(['enrollable_type' => 'alien', 'enrollable_id' => $student->id]))->assertSessionHasErrors('enrollable_type');
        $this->post('/biometric/enrollments', $this->map(['device_user_id' => str_repeat('9', 192), 'enrollable_id' => $student->id]))->assertSessionHasErrors('device_user_id');
        $this->post('/biometric/enrollments', $this->map(['device_user_id' => '', 'enrollable_id' => $student->id]))->assertSessionHasErrors('device_user_id');
    }

    public function test_a_failed_mapping_goes_back_to_the_form(): void
    {
        $this->from('/biometric/enrollments/create')
            ->post('/biometric/enrollments', $this->map(['enrollable_id' => 987654]))
            ->assertRedirect('/biometric/enrollments/create');
    }

    public function test_the_search_page_survives_hand_edited_query_strings(): void
    {
        $this->get('/biometric/enrollments/create?q[]=x&device_user_id[]=1&type[]=staff&device_id[]=3')->assertOk();
        $this->get('/biometric/enrollments/create?q='.str_repeat('a', 5000))->assertOk();
    }
}
