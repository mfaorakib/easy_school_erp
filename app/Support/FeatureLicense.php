<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Which paid-for features this school is entitled to see.
 *
 * A school that has not bought the Question Paper module used to still see
 * its whole sidebar group and only hit a 403 on clicking -- which reads as a
 * broken system rather than an unbought one, and sends the school to support.
 * The sidebar now asks here first, so an unlicensed feature is simply absent.
 *
 * This deliberately lives in core app/ and reads the table directly rather
 * than calling Modules\QuestionBank\Services\LicenseService: the sidebar has
 * to be able to answer "is this licensed?" even when the module is disabled
 * or removed, and importing its classes would make the core depend on an
 * optional module. The 403 middleware inside the module stays exactly as it
 * was -- this only decides what is DISPLAYED. Hiding a menu is not security;
 * the middleware is, and it still runs on every route.
 *
 * Answers are memoised per request: the sidebar asks once per group and once
 * per link, which would otherwise be a query each on every page.
 */
class FeatureLicense
{
    /** Sidebar group key => the feature that has to be licensed for it to show. */
    private const GATED_GROUPS = [
        'question_bank' => 'question_bank',
        'biometric' => 'biometric',
    ];

    /** @var array<string,bool> */
    private array $cache = [];

    /** True when $featureKey is bought, switched on, and not expired. */
    public function isActive(string $featureKey): bool
    {
        if (array_key_exists($featureKey, $this->cache)) {
            return $this->cache[$featureKey];
        }

        return $this->cache[$featureKey] = $this->lookup($featureKey);
    }

    /**
     * True when this sidebar group should be hidden for want of a licence.
     * An ungated group is never hidden by this, so every other module is
     * untouched.
     */
    public function hidesGroup(string $groupKey): bool
    {
        $feature = self::GATED_GROUPS[$groupKey] ?? null;

        return $feature !== null && ! $this->isActive($feature);
    }

    /** Every gated group key, licensed or not -- for the Super Admin screen. */
    public static function gatedGroups(): array
    {
        return self::GATED_GROUPS;
    }

    private function lookup(string $featureKey): bool
    {
        try {
            $row = DB::table('qb_licenses')->where('feature_key', $featureKey)->first();
        } catch (\Throwable) {
            // Table absent (fresh checkout, module never migrated). Treating
            // that as "not licensed" would hide the menu on a dev machine
            // that simply has not migrated yet, so stay visible and let the
            // route's own middleware decide.
            return true;
        }

        if (! $row || ! $row->is_active) {
            return false;
        }

        if ($row->expires_at === null) {
            return true;
        }

        // expires_at is a DATE, meaning "paid through the end of this day" --
        // so it is read in the SCHOOL's timezone, not the app's. The app runs
        // in UTC while a Bangladeshi school is six hours ahead, so an expiry
        // judged in UTC would keep a lapsed feature alive until 6am local the
        // following morning.
        return Carbon::parse($row->expires_at, $this->schoolTimezone())
            ->endOfDay()
            ->isFuture();
    }

    /**
     * The school's own timezone, read straight from the settings table.
     *
     * Deliberately not via Modules\Settings\Services\SettingsService: this
     * class is core and must keep working when optional modules are absent.
     * Falls back to the app timezone when the setting is missing.
     */
    private function schoolTimezone(): string
    {
        try {
            $tz = DB::table('settings')->where('key', 'timezone')->value('value');
        } catch (\Throwable) {
            $tz = null;
        }

        return is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true)
            ? $tz
            : (string) config('app.timezone', 'UTC');
    }
}
