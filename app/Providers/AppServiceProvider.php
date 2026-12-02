<?php

namespace App\Providers;

use App\Support\MailConfigurator;
use App\Support\SchoolTimezone;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Route::trashRoutes('groups', FeeGroupController::class, 'groups') adds the
        // restore / force-delete / bulk endpoints the trash UI posts to (see
        // App\Core\Concerns\ManagesTrash). Call it inside the same prefix/name group
        // as the resource. `{id}` (not model binding) because a trashed row is not
        // resolvable by implicit binding.
        //
        // Registered here, not in boot(): the modules load their route files while
        // THEIR providers boot, which can happen before this provider's boot().
        Route::macro('trashRoutes', function (string $uri, string $controller, string $name) {
            Route::post($uri.'/bulk', [$controller, 'bulk'])->name($name.'.bulk');
            Route::post($uri.'/{id}/restore', [$controller, 'restore'])->name($name.'.restore');
            Route::delete($uri.'/{id}/force', [$controller, 'forceDestroy'])->name($name.'.force');
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings > Email writes SMTP credentials to the DB, but nothing ever
        // applied them, so all mail silently went to the log driver. Apply them
        // lazily the first time a mailer is resolved — doing it here rather
        // than eagerly keeps `artisan migrate` on a fresh database (where the
        // settings table does not exist yet) from failing.
        $this->app->resolving('mail.manager', fn () => MailConfigurator::apply());

        // Every notification in app/Notifications is ShouldQueue, so the mail
        // that matters most is sent by the queue worker — a long-lived process
        // that resolves the mail manager once and would otherwise keep the
        // config from whenever it booted. Re-apply per job so a settings change
        // takes effect without restarting the worker.
        Event::listen(JobProcessing::class, function () {
            MailConfigurator::apply();
            app()->forgetInstance('mail.manager');
            SchoolTimezone::apply();
        });

        // Artisan commands and the scheduler have no request, so SetTimezone never ran
        // for them and they stamped times in UTC while the browser stamped local time.
        Event::listen(CommandStarting::class, fn () => SchoolTimezone::apply());

        // One pager design for every ->links() / ->paginate() in the system.
        Paginator::defaultView('vendor.pagination.ui');
        Paginator::defaultSimpleView('vendor.pagination.ui-simple');
    }
}
