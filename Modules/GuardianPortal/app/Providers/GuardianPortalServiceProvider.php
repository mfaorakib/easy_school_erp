<?php

namespace Modules\GuardianPortal\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Modules\GuardianPortal\View\Composers\PortalLayoutComposer;
use Nwidart\Modules\Support\ModuleServiceProvider;

class GuardianPortalServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'GuardianPortal';

    protected string $nameLower = 'guardianportal';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Shared portal building blocks, used as <x-gp::card>, <x-gp::badge>, …
        Blade::anonymousComponentPath(module_path($this->name, 'resources/views/components'), 'gp');

        // Only the layout is composed — components and pages stay query-free.
        View::composer('guardianportal::layouts.portal', PortalLayoutComposer::class);
    }
}
