<?php

namespace Modules\QuestionBank\Services;

use Modules\QuestionBank\Models\QbLicense;

/**
 * The single seam between "is this feature licensed" and however that's
 * actually decided. Today it's one row in this school's own database,
 * toggled only via `php artisan license:activate/deactivate` (never a
 * Settings screen a school's own Super Admin can reach). If this app is
 * ever sold to more than one school, swap this class's internals for a
 * call to a real central license server — nothing else in the module
 * (middleware, controllers, views) has to change.
 */
class LicenseService
{
    public function isActive(string $featureKey): bool
    {
        $license = QbLicense::where('feature_key', $featureKey)->first();
        if (! $license || ! $license->is_active) {
            return false;
        }

        return ! $license->expires_at || ! $license->expires_at->isPast();
    }

    public function activate(string $featureKey, ?string $until = null, ?string $note = null): QbLicense
    {
        return QbLicense::updateOrCreate(
            ['feature_key' => $featureKey],
            ['is_active' => true, 'expires_at' => $until, 'note' => $note]
        );
    }

    public function deactivate(string $featureKey): void
    {
        QbLicense::where('feature_key', $featureKey)->update(['is_active' => false]);
    }

    public function status(string $featureKey): ?QbLicense
    {
        return QbLicense::where('feature_key', $featureKey)->first();
    }
}
