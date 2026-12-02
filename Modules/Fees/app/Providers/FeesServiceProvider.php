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
     * Fee reminders are checked every morning at 9, but the school's rules decide who actually gets one:
     * a fee that is overdue or about to fall due, and not the same family again within the repeat window
     * (a week by default). That is what makes daily safe - it was monthly before, which both missed fees
     * that fell due mid-month and could not chase an overdue one more than once a month.
     * Whether it runs at all, and the minimum amount, are on Fees → Reminders.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('fees:remind-due')
            ->dailyAt('09:00')
            ->withoutOverlapping();
    }
}
