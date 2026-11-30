<?php

namespace App\Providers;

use App\Support\MailConfigurator;
use App\Support\SchoolTimezone;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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
    }
}
