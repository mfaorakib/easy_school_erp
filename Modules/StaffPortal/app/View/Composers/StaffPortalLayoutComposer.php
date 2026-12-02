<?php

namespace Modules\StaffPortal\View\Composers;

use Illuminate\View\View;
use Modules\Builder\Models\SiteSetting;
use Modules\Builder\Services\BuilderService;
use Modules\Settings\Services\SettingsService;

/**
 * Feeds the staff portal shell (app bar, sidebar, tab bar) with the school's own
 * name and logo, so the portal wears the school's identity — never the product name.
 */
class StaffPortalLayoutComposer
{
    public function __construct(private readonly SettingsService $settings) {}

    public function compose(View $view): void
    {
        $site = SiteSetting::current();

        // The name saved in Settings → General wins; the website builder's site name is only a fallback.
        $name = $this->settings->get('school_name') ?: ($site->site_name ?: config('app.name'));

        $view->with([
            'portalSchoolName' => $name,
            'portalSchoolLogo' => BuilderService::media($site->logo_path),
        ]);
    }
}
