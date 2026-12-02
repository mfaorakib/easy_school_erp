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
    protected array $commands = [
        \Modules\AcademicCore\Console\Commands\RiskScanCommand::class,
        \Modules\AcademicCore\Console\Commands\RemindStudentFollowUps::class,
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
     * @param  $schedule
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        // Early-warning scan (low attendance, long absences, big dues, failing ...): tells each
        // class teacher once about students who newly turned critical. Early morning, before
        // the school day, so the notification is waiting when the teacher opens the app.
        $schedule->command('students:risk-scan')->dailyAt('06:30')->withoutOverlapping();

        // Counselling / parent-meeting follow-ups: the person who recorded the meeting is told
        // on the day its follow-up date arrives (once per meeting).
        $schedule->command('care:remind-followups')->dailyAt('07:00')->withoutOverlapping();
    }

    public function boot(): void
    {
        parent::boot();

        // The same views are also reachable as `academic::...` (the short name the student
        // profile's partials are referred to by), next to the module's own `academiccore::`.
        view()->addNamespace('academic', module_path($this->name, 'resources/views'));

        // A new session starts with the previous one's classes, sections, subjects and
        // groups (see AcademicStructureCloner) instead of with none.
        AcademicYearService::registerCloner(
            fn (int $from, int $to) => app(AcademicStructureCloner::class)->clone($from, $to),
            'academic-structure',
        );
    }
}
