<?php

namespace Modules\Settings\Providers;

use App\Support\School;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\View;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SettingsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Settings';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'settings';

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

        // The layouts title every page "<page> - {config('app.name')}", so the name a school
        // saves under Settings > General never reached the browser tab. Hand the layouts the
        // school's own name (the app name stays the fallback) when they render.
        View::composer(['layouts.admin', 'layouts.app'], function () {
            config(['app.name' => School::name()]);
        });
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
