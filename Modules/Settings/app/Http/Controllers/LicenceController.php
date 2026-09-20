<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\FeatureLicense;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What this school has bought -- READ ONLY, on purpose.
 *
 * Switching a feature on is a vendor act, not a customer one. The Super
 * Admin of a school is the customer, so a screen here that could activate
 * anything would let a school licence itself for free. Activation stays in
 * the artisan commands, which need shell access to the server.
 *
 * What the screen is for: a school that has not bought a feature otherwise
 * has no way to learn it exists (its menu is hidden by FeatureLicense), and
 * a school that HAS bought one has no way to see when it runs out. Both are
 * answered here without granting anything.
 */
class LicenceController extends Controller implements HasMiddleware
{
    /**
     * Everything sellable, whether or not a licence row exists for it.
     *
     * A feature nobody has bought has no row at all, so the table alone
     * cannot list what is available -- that has to be stated here.
     */
    private const CATALOGUE = [
        'question_bank' => [
            'name'  => 'ui.qb_papers',
            'blurb' => 'ui.licence_question_bank_blurb',
        ],
        'biometric' => [
            'name'  => 'ui.biometric_devices',
            'blurb' => 'ui.licence_biometric_blurb',
        ],
    ];

    public static function middleware(): array
    {
        // settings.view only: there is no update action to guard.
        return [new Middleware('permission:settings.view')];
    }

    public function index(FeatureLicense $gate)
    {
        $rows = $this->rows();

        return view('settings::licences', [
            'rows'        => $rows,
            'gate'        => $gate,
            'anyExpiring' => collect($rows)->contains(fn ($r) => $r['expiring_soon']),
        ]);
    }

    /** One row per sellable feature, merged with whatever the licence table holds. */
    private function rows(): array
    {
        try {
            $licences = DB::table('qb_licenses')->get()->keyBy('feature_key');
        } catch (\Throwable) {
            $licences = collect();   // table not migrated yet
        }

        $gate = app(FeatureLicense::class);
        $rows = [];

        foreach (self::CATALOGUE as $key => $meta) {
            $row    = $licences->get($key);
            $active = $gate->isActive($key);
            $expiry = $row?->expires_at ? Carbon::parse($row->expires_at) : null;

            $rows[] = [
                'key'           => $key,
                'name'          => __($meta['name']),
                'blurb'         => __($meta['blurb']),
                'active'        => $active,
                'expires_at'    => $expiry,
                // Warn while there is still time to renew, not after it lapses.
                'expiring_soon' => $active && $expiry !== null && $expiry->diffInDays(now()) <= 30,
                'days_left'     => $active && $expiry !== null ? (int) ceil(now()->diffInDays($expiry, false)) : null,
            ];
        }

        return $rows;
    }
}
