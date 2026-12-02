<?php

namespace Modules\Biometric\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Models\BiometricLog;
use Modules\Biometric\Tests\BiometricTestCase;
use Modules\Biometric\Tests\Concerns\AssertsTrashContract;

/** Soft delete + trash for devices and mappings, the read-only logs, plus QA BM-1 and GW-1. */
class BiometricTrashTest extends BiometricTestCase
{
    use AssertsTrashContract;

    private function student(string $name): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->classAndSection());
    }

    private function uniqueDevice(string $label): BiometricDevice
    {
        return $this->device(['name' => $label, 'ip_address' => '10.20.'.random_int(1, 250).'.'.random_int(1, 250), 'port' => random_int(1000, 60000)]);
    }

    private function mapping(string $label): BiometricEnrollment
    {
        return BiometricEnrollment::create([
            'biometric_device_id' => $this->uniqueDevice('Gate '.$label)->id,
            'device_user_id' => $label,
            'enrollable_type' => Student::class,
            'enrollable_id' => $this->student($label)->id,
        ]);
    }

    public function test_devices_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->uniqueDevice($n), 'biometric.devices', 'devices');
    }

    public function test_mappings_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->mapping($n), 'biometric.enrollments', 'enrollments');
    }

    public function test_the_lists_are_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->uniqueDevice($n), 'biometric.devices', 'devices');
    }

    public function test_deleting_without_permission_is_forbidden(): void
    {
        $this->assertDeleteNeedsPermission(fn ($n) => $this->uniqueDevice($n), 'biometric.devices');
    }

    public function test_punch_logs_are_view_only_and_paginated(): void
    {
        $device = $this->device();
        foreach (range(1, 60) as $i) {
            BiometricLog::create(['biometric_device_id' => $device->id, 'device_user_id' => (string) $i, 'punch_time' => now()->subMinutes($i)]);
        }

        $this->assertFalse(Route::has('biometric.logs.destroy'), 'a punch log is an audit row: no delete route');
        $this->get(route('biometric.logs.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 60');
        $this->get(route('biometric.logs.index', ['q' => '59']))->assertOk()->assertViewHas('logs', fn ($p) => $p->total() === 1);

        $log = BiometricLog::firstOrFail();
        $this->get(route('biometric.logs.show', $log))->assertOk()->assertSee($log->device_user_id);
        $this->delete('/biometric/logs/'.$log->id)->assertStatus(405);
    }

    public function test_a_device_deleted_forever_keeps_its_punch_history(): void
    {
        $device = $this->uniqueDevice('Old');
        $log = BiometricLog::create(['biometric_device_id' => $device->id, 'device_user_id' => '7', 'punch_time' => now()]);
        $device->delete();

        $this->delete(route('biometric.devices.force', $device->id))->assertSessionHas('status');

        $this->assertNotNull(BiometricLog::find($log->id));
    }

    // ---- QA BM-1

    public function test_only_private_network_addresses_are_accepted(): void
    {
        foreach (['127.0.0.1', '8.8.8.8', '169.254.1.1', '0.0.0.0', '172.32.0.1', '::1', '2001:db8::1', '11.0.0.1'] as $bad) {
            $this->post('/biometric/devices', $this->devicePost(['ip_address' => $bad]))->assertSessionHasErrors('ip_address');
        }
        $this->assertSame(0, BiometricDevice::count());

        foreach (['10.1.2.3', '172.16.0.9', '172.31.255.1', '192.168.1.201', 'fd00::5'] as $i => $good) {
            $this->post('/biometric/devices', $this->devicePost(['ip_address' => $good, 'name' => 'Dev '.$i]))->assertSessionHasNoErrors();
        }
        $this->assertSame(5, BiometricDevice::count());
    }

    public function test_the_same_address_and_port_cannot_be_used_twice(): void
    {
        $this->post('/biometric/devices', $this->devicePost(['ip_address' => '192.168.1.60', 'port' => 4370]))->assertSessionHasNoErrors();

        $this->post('/biometric/devices', $this->devicePost(['name' => 'Twin', 'ip_address' => '192.168.1.60', 'port' => 4370]))->assertSessionHasErrors('ip_address');
        $this->post('/biometric/devices', $this->devicePost(['name' => 'Other port', 'ip_address' => '192.168.1.60', 'port' => 4371]))->assertSessionHasNoErrors();
        $this->assertSame(2, BiometricDevice::count());

        // Saving a device again with its own address is fine.
        $first = BiometricDevice::where('port', 4370)->firstOrFail();
        $this->put("/biometric/devices/{$first->id}", $this->devicePost(['ip_address' => '192.168.1.60', 'port' => 4370]))->assertSessionHasNoErrors();
    }

    public function test_a_trashed_device_still_holds_its_address(): void
    {
        $device = $this->device(['ip_address' => '192.168.1.70', 'port' => 4370]);
        $device->delete();

        $this->post('/biometric/devices', $this->devicePost(['ip_address' => '192.168.1.70', 'port' => 4370]))->assertSessionHasErrors('ip_address');
        $this->assertStringContainsString('Trash', session('errors')->first('ip_address'));
    }

    // ---- QA GW-1

    public function test_testing_an_unreachable_device_answers_quickly_with_a_clear_message(): void
    {
        // 10.255.255.1 is private and (almost certainly) not answering.
        $device = $this->device(['ip_address' => '10.255.255.1', 'port' => 4370]);

        $started = microtime(true);
        $this->post("/biometric/devices/{$device->id}/test")->assertRedirect()->assertSessionHasErrors('connection');
        $elapsed = microtime(true) - $started;

        $this->assertLessThan(7, $elapsed, 'the connection test must not hang for ~10 seconds');
        $this->assertStringContainsString('switched on', session('errors')->first('connection'));
    }

    // ---- mapping rules with the trash

    public function test_a_mapping_in_the_trash_still_holds_its_keys_and_says_so(): void
    {
        $device = $this->device();
        $ann = $this->student('Ann');
        $bea = $this->student('Bea');
        $this->post('/biometric/enrollments', ['biometric_device_id' => $device->id, 'device_user_id' => '5', 'enrollable_type' => 'student', 'enrollable_id' => $ann->id])->assertSessionHasNoErrors();
        BiometricEnrollment::firstOrFail()->delete();

        $this->post('/biometric/enrollments', ['biometric_device_id' => $device->id, 'device_user_id' => '5', 'enrollable_type' => 'student', 'enrollable_id' => $bea->id])
            ->assertSessionHasErrors('device_user_id');
        $this->assertStringContainsString('Trash', session('errors')->first('device_user_id'));

        $this->post('/biometric/enrollments', ['biometric_device_id' => $device->id, 'device_user_id' => '6', 'enrollable_type' => 'student', 'enrollable_id' => $ann->id])
            ->assertSessionHasErrors('enrollable_id');
    }

    public function test_the_mapping_form_posts_through_the_person_picker_and_can_be_edited(): void
    {
        $device = $this->device();
        $staff = $this->staffMember();

        $this->get(route('biometric.enrollments.create', ['device_id' => $device->id, 'device_user_id' => '33']))->assertOk()->assertSee('value="33"', false);

        $this->post('/biometric/enrollments', ['biometric_device_id' => $device->id, 'device_user_id' => '33', 'enrollable_type' => 'staff', 'staff_id' => $staff->id])
            ->assertSessionHasNoErrors();
        $row = BiometricEnrollment::firstOrFail();
        $this->assertSame($staff->id, $row->enrollable_id);

        $this->get(route('biometric.enrollments.edit', $row))->assertOk();
        $this->put(route('biometric.enrollments.update', $row), ['biometric_device_id' => $device->id, 'device_user_id' => '34', 'enrollable_type' => 'staff', 'enrollable_id' => $staff->id])
            ->assertSessionHasNoErrors();
        $this->assertSame('34', $row->fresh()->device_user_id);
    }

    public function test_the_settings_form_saves(): void
    {
        $this->get(route('biometric.settings.edit'))->assertOk();
        $this->put(route('biometric.settings.update'), [
            'staff_day_start' => '09:30', 'staff_late_grace_minutes' => 10, 'student_day_start' => '08:15', 'student_late_grace_minutes' => 5,
        ])->assertSessionHasNoErrors()->assertRedirect(route('biometric.settings.edit'));
        $this->put(route('biometric.settings.update'), [
            'staff_day_start' => '09:30', 'staff_late_grace_minutes' => 999, 'student_day_start' => '08:15', 'student_late_grace_minutes' => 5,
        ])->assertSessionHasErrors('staff_late_grace_minutes');
    }
}
