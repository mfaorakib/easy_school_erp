<?php

namespace Modules\Biometric\Console\Commands;

use Illuminate\Console\Command;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Services\BiometricSyncService;

class SyncBiometricDevices extends Command
{
    protected $signature = 'biometric:sync {device? : A specific biometric_devices.id to sync, otherwise every active device} {--force : Sync even if the device is not due yet}';

    protected $description = 'Pull attendance punches from active ZKTeco devices and fill in staff/student attendance';

    public function handle(BiometricSyncService $service): int
    {
        $devices = $this->argument('device')
            ? BiometricDevice::where('id', $this->argument('device'))->get()
            : BiometricDevice::where('is_active', true)->get();

        if ($devices->isEmpty()) {
            $this->warn('No active biometric devices to sync.');

            return self::SUCCESS;
        }

        $hadFailure = false;

        foreach ($devices as $device) {
            if (! $this->option('force') && ! $device->isDueForSync()) {
                continue;
            }

            try {
                $result = $service->syncDevice($device);
                $this->info("[{$device->name}] imported {$result['imported']}, staff attendance {$result['staff_written']}, student attendance {$result['students_written']}.");
            } catch (\Throwable $e) {
                $hadFailure = true;
                $this->error("[{$device->name}] sync failed: {$e->getMessage()}");
            }
        }

        return $hadFailure ? self::FAILURE : self::SUCCESS;
    }
}
