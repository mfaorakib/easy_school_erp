<?php

namespace Modules\GuardianPortal\View\Composers;

use Illuminate\View\View;
use Modules\Access\Enums\Role;
use Modules\Builder\Models\SiteSetting;
use Modules\Builder\Services\BuilderService;
use Modules\GuardianPortal\Services\GuardianPortalService;
use Modules\GuardianPortal\Services\PortalOverviewService;
use Modules\Settings\Services\SettingsService;

/**
 * Feeds the portal shell (app bar, sidebar, bottom tab bar) with what it needs
 * on every page: the school's name and logo, the students this session may
 * see, and which one the page is about. Doing it here keeps the layout from
 * querying, and keeps every controller from having to remember to pass it.
 */
class PortalLayoutComposer
{
    public function __construct(
        private readonly GuardianPortalService $portal,
        private readonly PortalOverviewService $overview,
        private readonly SettingsService $settings,
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();
        $children = $user ? $this->portal->children($user) : collect();
        $site = SiteSetting::current();

        // The name saved in Settings → General wins; the website builder's
        // site name is only a fallback for schools that never set it.
        $name = $this->settings->get('school_name') ?: ($site->site_name ?: config('app.name'));

        $view->with([
            'portalChildren' => $children,
            'portalActiveChild' => $this->overview->activeChild($children),
            'portalIsStudent' => (bool) $user?->hasRole(Role::Student->value),
            'portalSchoolName' => $name,
            'portalSchoolLogo' => BuilderService::media($site->logo_path),
        ]);
    }
}
