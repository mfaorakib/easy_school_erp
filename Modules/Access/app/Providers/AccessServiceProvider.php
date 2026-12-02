<?php

namespace Modules\Access\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Modules\Access\Http\Middleware\EndSessionsAfterPasswordChange;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AccessServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Access';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'access';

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

        // QA PW-2: changing a password must end the account's OTHER sessions. Auth::logoutOtherDevices()
        // only works when this middleware compares each session's stored password hash on every
        // request: a session started under the old password no longer matches and is signed out,
        // while the session that changed it is re-stamped. A password reset by an admin or by
        // e-mail ends the account's sessions the same way.
        // Through the HTTP kernel, not the router: the kernel re-syncs its own group list to the router
        // when it is first resolved (which in tests and artisan is AFTER providers boot) and would drop
        // an entry pushed straight onto the router.
        $this->app->make(HttpKernel::class)->appendMiddlewareToGroup('web', EndSessionsAfterPasswordChange::class);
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
