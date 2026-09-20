<?php

namespace Modules\QuestionBank\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\QuestionBank\Console\Commands\ActivateLicense;
use Modules\QuestionBank\Console\Commands\DeactivateLicense;
use Modules\QuestionBank\Console\Commands\LicenseStatus;

class QuestionBankServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'QuestionBank';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'questionbank';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        ActivateLicense::class,
        DeactivateLicense::class,
        LicenseStatus::class,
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
     * Define module schedules.
     * 
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
