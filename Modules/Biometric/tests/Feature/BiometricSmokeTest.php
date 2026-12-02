<?php

namespace Modules\Biometric\Tests\Feature;

use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Models\BiometricLog;
use Modules\Biometric\Tests\BiometricTestCase;

/** Every index / create / show / edit page renders for a super-admin (Blade errors are otherwise invisible). */
class BiometricSmokeTest extends BiometricTestCase
{
    public function test_every_biometric_page_renders(): void
    {
        $device = $this->device(['location' => 'Main gate', 'last_synced_at' => now(), 'last_sync_status' => 'success', 'last_sync_message' => '3 new punch(es) imported.']);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rafi'] + $this->classAndSection());
        $enrollment = BiometricEnrollment::create([
            'biometric_device_id' => $device->id, 'device_user_id' => '12', 'enrollable_type' => Student::class, 'enrollable_id' => $student->id,
        ]);
        $mapped = BiometricLog::create(['biometric_device_id' => $device->id, 'device_user_id' => '12', 'punch_time' => now(), 'enrollable_type' => Student::class, 'enrollable_id' => $student->id]);
        BiometricLog::create(['biometric_device_id' => $device->id, 'device_user_id' => '99', 'punch_time' => now()]);   // unmapped

        $pages = [
            route('biometric.devices.index'), route('biometric.devices.index', ['trashed' => 1]), route('biometric.devices.create'),
            route('biometric.devices.show', $device), route('biometric.devices.edit', $device),
            route('biometric.enrollments.index'), route('biometric.enrollments.index', ['trashed' => 1]), route('biometric.enrollments.create'),
            route('biometric.enrollments.show', $enrollment), route('biometric.enrollments.edit', $enrollment),
            route('biometric.logs.index'), route('biometric.logs.show', $mapped), route('biometric.settings.edit'),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('biometric.enrollments.index'))->assertSee('Rafi')->assertSee('99');
        $this->get(route('biometric.devices.show', $device))->assertSee('Main gate');
    }
}
