<?php

namespace Modules\AcademicCore\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\AcademicCore\Services\AcademicStructureCloner;
use Modules\Foundation\Services\AcademicYearService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AcademicCoreServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'AcademicCore';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'academiccore';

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

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }

    public function boot(): void
    {
        parent::boot();

        // A new session starts with the previous one's classes, sections, subjects and
        // groups (see AcademicStructureCloner) instead of with none.
        AcademicYearService::registerCloner(
            fn (int $from, int $to) => app(AcademicStructureCloner::class)->clone($from, $to),
            'academic-structure',
        );
    }
}
