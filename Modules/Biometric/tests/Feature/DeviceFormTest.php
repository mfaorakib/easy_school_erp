<?php

namespace Modules\Biometric\Tests\Feature;

use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Tests\BiometricTestCase;

/**
 * The device form. comm_key is an UNSIGNED INT column, so anything above
 * 4,294,967,295 was "out of range" from MySQL - a 500 instead of a message.
 */
class DeviceFormTest extends BiometricTestCase
{
    public function test_the_largest_comm_key_the_column_holds_is_accepted(): void
    {
        $this->post('/biometric/devices', $this->devicePost(['comm_key' => 4294967295]))->assertSessionHasNoErrors();

        $this->assertSame(4294967295, BiometricDevice::firstOrFail()->comm_key);
    }

    public function test_a_comm_key_beyond_the_column_is_a_validation_error(): void
    {
        $this->post('/biometric/devices', $this->devicePost(['comm_key' => 4294967296]))->assertSessionHasErrors('comm_key');
        $this->post('/biometric/devices', $this->devicePost(['comm_key' => '99999999999999999999']))->assertSessionHasErrors('comm_key');
        $this->post('/biometric/devices', $this->devicePost(['comm_key' => -1]))->assertSessionHasErrors('comm_key');

        $this->assertSame(0, BiometricDevice::count());
    }

    public function test_a_comm_key_beyond_the_column_cannot_be_saved_through_an_edit_either(): void
    {
        $device = $this->device();

        $this->put("/biometric/devices/{$device->id}", $this->devicePost(['comm_key' => 4294967296]))->assertSessionHasErrors('comm_key');
    }

    public function test_a_blank_comm_key_means_zero(): void
    {
        $this->post('/biometric/devices', $this->devicePost(['comm_key' => '']))->assertSessionHasNoErrors();

        $this->assertSame(0, BiometricDevice::firstOrFail()->comm_key);
    }

    public function test_an_ipv6_address_is_accepted_and_stored(): void
    {
        // fd00::/8 is the IPv6 private (unique-local) range - a public 2001:db8:: address would be refused.
        $this->post('/biometric/devices', $this->devicePost(['ip_address' => 'fd12:3456:789a::7334']))->assertSessionHasNoErrors();

        $this->assertSame('fd12:3456:789a::7334', BiometricDevice::firstOrFail()->ip_address);
    }

    public function test_things_that_are_not_ip_addresses_are_rejected(): void
    {
        foreach (['not-an-ip', '999.1.1.1', '192.168.1', '[::1]', 'http://10.0.0.1', str_repeat('1', 60)] as $bad) {
            $this->post('/biometric/devices', $this->devicePost(['ip_address' => $bad]))->assertSessionHasErrors('ip_address');
        }
    }

    public function test_the_other_numeric_and_text_fields_are_bounded(): void
    {
        $this->post('/biometric/devices', $this->devicePost(['port' => 65536]))->assertSessionHasErrors('port');
        $this->post('/biometric/devices', $this->devicePost(['port' => 0]))->assertSessionHasErrors('port');
        $this->post('/biometric/devices', $this->devicePost(['sync_interval_minutes' => 1441]))->assertSessionHasErrors('sync_interval_minutes');
        $this->post('/biometric/devices', $this->devicePost(['name' => str_repeat('a', 151)]))->assertSessionHasErrors('name');
        $this->post('/biometric/devices', $this->devicePost(['location' => str_repeat('অ', 151)]))->assertSessionHasErrors('location');

        $this->post('/biometric/devices', $this->devicePost(['name' => str_repeat('অ', 150), 'location' => str_repeat('অ', 150)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, BiometricDevice::count());
    }

    public function test_the_form_can_actually_switch_a_device_off(): void
    {
        $device = $this->device();

        // An unticked checkbox posts nothing, so the form sends a hidden 0 ahead of it.
        $html = $this->get("/biometric/devices/{$device->id}/edit")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input type="hidden" name="is_active" value="0">\s*<input [^>]*type="checkbox" name="is_active" value="1"/', $html);

        $this->put("/biometric/devices/{$device->id}", $this->devicePost(['is_active' => '0']))->assertSessionHasNoErrors();
        $this->assertFalse($device->fresh()->is_active);

        $this->put("/biometric/devices/{$device->id}", $this->devicePost(['is_active' => '1']))->assertSessionHasNoErrors();
        $this->assertTrue($device->fresh()->is_active);
    }

    public function test_a_failed_connection_test_or_sync_is_a_message_not_a_500(): void
    {
        $closed = $this->device(['ip_address' => '127.0.0.1', 'port' => 1]);

        $this->post("/biometric/devices/{$closed->id}/test")->assertRedirect()->assertSessionHasErrors('connection');
        $this->post("/biometric/devices/{$closed->id}/sync")->assertRedirect()->assertSessionHasErrors('connection');

        $this->assertSame('error', $closed->fresh()->last_sync_status);
    }

    public function test_the_logs_page_survives_hand_edited_filters(): void
    {
        $this->get('/biometric/logs?date=garbage&device_id=abc')->assertOk();
        $this->get('/biometric/logs?date[]=1&device_id[]=1')->assertOk();
        $this->get('/biometric/logs?date=2026-02-31&device_id=99999999999999999999999')->assertOk();
    }
}
