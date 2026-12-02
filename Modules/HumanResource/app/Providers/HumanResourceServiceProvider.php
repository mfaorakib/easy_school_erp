<?php

namespace Modules\HumanResource\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Modules\HumanResource\Http\Middleware\EnsureAccountIsActive;
use Nwidart\Modules\Support\ModuleServiceProvider;

class HumanResourceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'HumanResource';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'humanresource';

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

        // A login that has been switched off (resignation approved, staff made
        // inactive) must also end the session the person already has open.
        // Through the kernel, not the router: the kernel re-copies its own group list onto the router
        // whenever middleware is changed, which would silently drop a middleware added to the router alone.
        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', EnsureAccountIsActive::class);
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
