<?php

namespace Modules\Biometric\Tests\Feature;

use Modules\Attendance\Models\StaffAttendance;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Models\BiometricLog;
use Modules\Biometric\Services\BiometricSyncService;
use Modules\Biometric\Support\ZktecoClient;
use Modules\Biometric\Tests\BiometricTestCase;
use Modules\Biometric\Tests\Concerns\BuildsDevicePackets;
use Modules\HumanResource\Models\Staff;
use Modules\Settings\Services\SettingsService;

/**
 * A whole sync, with a stand-in for the physical terminal.
 *
 * The reported failure: one punch at hh:mm:0s made the time decoder return
 * `false`, a TypeError escaped, and the sync aborted - on every later run too,
 * because the bad record was still on the device.
 */
class SyncTest extends BiometricTestCase
{
    use BuildsDevicePackets;

    /** A sync service whose "device" replays the given raw 40-byte records. */
    private function serviceReplaying(string $records): BiometricSyncService
    {
        return new class($records, app(SettingsService::class)) extends BiometricSyncService
        {
            public function __construct(private string $records, SettingsService $settings)
            {
                parent::__construct($settings);
            }

            protected function makeClient(BiometricDevice $device): ZktecoClient
            {
                return new class($this->records) extends ZktecoClient
                {
                    public function __construct(private string $records)
                    {
                        parent::__construct('127.0.0.1');
                    }

                    public function connect(): void {}

                    public function disconnect(): void {}

                    public function getAttendanceLogs(): array
                    {
                        return $this->parseLegacyRecords($this->records);
                    }
                };
            }
        };
    }

    public function test_punches_with_single_digit_minutes_and_seconds_sync(): void
    {
        $device = $this->device();
        $records = $this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 0, 0))
            .$this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 5, 7))
            .$this->legacyRecord('102', $this->encodeTime(2026, 3, 9, 0, 0, 0))
            .$this->legacyRecord('103', $this->encodeTime(2026, 3, 9, 17, 9, 59));

        $result = $this->serviceReplaying($records)->syncDevice($device);

        $this->assertSame(4, $result['imported']);
        $this->assertSame(
            ['2026-03-09 00:00:00', '2026-03-09 08:00:00', '2026-03-09 08:05:07', '2026-03-09 17:09:59'],
            BiometricLog::orderBy('punch_time')->get()->map(fn ($l) => $l->punch_time->format('Y-m-d H:i:s'))->all()
        );
        $device->refresh();
        $this->assertSame('success', $device->last_sync_status);
        $this->assertSame('4 new punch(es) imported.', $device->last_sync_message);
    }

    public function test_one_corrupt_record_does_not_abort_the_sync(): void
    {
        $device = $this->device();
        $records = $this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 0, 5))
            .$this->legacyRecord('102', $this->encodeTime(2026, 2, 31, 8, 0, 0)) // a day that does not exist
            .$this->legacyRecord('103', $this->encodeTime(2026, 3, 9, 9, 9, 9));

        $service = $this->serviceReplaying($records);

        $this->assertSame(2, $service->syncDevice($device)['imported']);
        $this->assertSame(['101', '103'], BiometricLog::orderBy('device_user_id')->pluck('device_user_id')->all());
        $this->assertSame('success', $device->fresh()->last_sync_status);

        // ...and, the same bad record still being on the device, the next run is just as healthy.
        $this->assertSame(0, $service->syncDevice($device)['imported']);
        $this->assertSame('success', $device->fresh()->last_sync_status);
    }

    public function test_a_synced_punch_fills_in_the_mapped_persons_attendance(): void
    {
        $device = $this->device();
        $staff = $this->staffMember();
        BiometricEnrollment::create([
            'biometric_device_id' => $device->id, 'device_user_id' => '101',
            'enrollable_type' => Staff::class, 'enrollable_id' => $staff->id,
        ]);

        $result = $this->serviceReplaying($this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 0, 3)))->syncDevice($device);

        $this->assertSame(1, $result['staff_written']);
        $this->assertSame(1, StaffAttendance::where('staff_id', $staff->id)->count());
    }

    public function test_re_syncing_the_same_punches_imports_nothing_twice(): void
    {
        $device = $this->device();
        $service = $this->serviceReplaying($this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 1, 1)));

        $this->assertSame(1, $service->syncDevice($device)['imported']);
        $this->assertSame(0, $service->syncDevice($device)['imported']);
        $this->assertSame(1, BiometricLog::count());
    }
}
