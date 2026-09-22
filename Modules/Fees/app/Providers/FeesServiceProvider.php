<?php

namespace Modules\Fees\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Fees\Console\Commands\SendFeeDueReminders;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FeesServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Fees';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'fees';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        SendFeeDueReminders::class,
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
     * Fee reminders go out once a month, on the 1st at 9am — early enough in
     * the month to be actionable and infrequent enough that guardians do not
     * start ignoring them. `--min=1` keeps rounding-dust balances quiet.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('fees:remind-due', ['--min' => 1])
            ->monthlyOn(1, '09:00')
            ->withoutOverlapping();
    }
}
