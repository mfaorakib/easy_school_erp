<?php

namespace Modules\StaffPortal\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\View;
use Modules\StaffPortal\View\Composers\StaffPortalLayoutComposer;
use Nwidart\Modules\Support\ModuleServiceProvider;

class StaffPortalServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'StaffPortal';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'staffportal';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Only the layout is composed — pages stay query-free.
        View::composer('staffportal::layouts.portal', StaffPortalLayoutComposer::class);
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
