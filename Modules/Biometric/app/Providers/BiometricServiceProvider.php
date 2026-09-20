<?php

namespace Modules\Biometric\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Biometric\Console\Commands\SyncBiometricDevices;

class BiometricServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Biometric';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'biometric';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        SyncBiometricDevices::class,
    ];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Runs every 5 minutes, but the command itself skips any device whose
     * own sync_interval_minutes hasn't elapsed yet — so a device set to
     * sync hourly really does only get contacted about once an hour.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('biometric:sync')->everyFiveMinutes()->withoutOverlapping();
    }
}
