<?php

namespace Modules\Timetable\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Foundation\Services\AcademicYearService;
use Modules\Timetable\Models\Classroom;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TimetableServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Timetable';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'timetable';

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

        // Rooms are re-used session to session; a new session with none cannot seat
        // an exam or build a routine.
        AcademicYearService::registerCloner(function (int $from, int $to) {
            $have = Classroom::allYears()->where('academic_year_id', $to)->pluck('room_no')->all();

            foreach (Classroom::allYears()->where('academic_year_id', $from)->orderBy('id')->get() as $room) {
                if (! in_array($room->room_no, $have, true)) {
                    $copy = $room->replicate();
                    $copy->academic_year_id = $to;
                    $copy->save();
                }
            }
        }, 'timetable-classrooms');
    }
}
