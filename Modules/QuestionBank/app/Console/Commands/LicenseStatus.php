<?php

namespace Modules\QuestionBank\Console\Commands;

use App\Support\FeatureLicense;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\QuestionBank\Models\QbLicense;
use Modules\QuestionBank\Services\LicenseService;

class LicenseStatus extends Command
{
    // The feature is optional: with none, every licence is listed, which is
    // the question actually asked when checking over a school ("what has
    // this one paid for?") rather than one feature at a time.
    protected $signature = 'license:status {feature? : Leave empty to list every feature}';

    protected $description = 'Show whether a licensed feature is currently active for this school';

    public function handle(LicenseService $license, FeatureLicense $gate): int
    {
        $feature = $this->argument('feature');

        $rows = $feature
            ? QbLicense::where('feature_key', $feature)->get()
            : QbLicense::orderBy('feature_key')->get();

        if ($rows->isEmpty()) {
            $feature
                ? $this->warn("No license row for \"{$feature}\" — treated as inactive.")
                : $this->warn('No licence rows at all — every gated feature is hidden.');

            return self::SUCCESS;
        }

        $this->table(
            ['feature_key', 'is_active', 'expires_at', 'note', 'currently active?', 'in sidebar?'],
            $rows->map(fn (QbLicense $row) => [
                $row->feature_key,
                $row->is_active ? 'yes' : 'no',
                $row->expires_at?->toDateString() ?? 'never',
                Str::limit($row->note ?? '', 28),
                $license->isActive($row->feature_key) ? 'YES' : 'NO',
                // What the school actually SEES -- the same gate the sidebar
                // uses, so this column cannot drift from the real menu.
                $this->sidebarState($gate, $row->feature_key),
            ])->all()
        );

        if (! $feature) {
            $this->newLine();
            $this->line('  <fg=gray>Activate:   php artisan license:activate <feature> [--until=YYYY-MM-DD] [--note="..."]</>');
            $this->line('  <fg=gray>Deactivate: php artisan license:deactivate <feature></>');
        }

        return self::SUCCESS;
    }

    /** Whether this feature's sidebar group shows, for a feature that gates one. */
    private function sidebarState(FeatureLicense $gate, string $featureKey): string
    {
        $group = array_search($featureKey, FeatureLicense::gatedGroups(), true);

        if ($group === false) {
            return '—';   // nothing in the menu is gated on this feature
        }

        return $gate->hidesGroup($group) ? 'hidden' : 'shown';
    }
}
