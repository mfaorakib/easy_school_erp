<?php

namespace Modules\QuestionBank\Console\Commands;

use Illuminate\Console\Command;
use Modules\QuestionBank\Services\LicenseService;

class LicenseStatus extends Command
{
    protected $signature = 'license:status {feature}';

    protected $description = 'Show whether a licensed feature is currently active for this school';

    public function handle(LicenseService $license): int
    {
        $row = $license->status($this->argument('feature'));

        if (! $row) {
            $this->warn("No license row for \"{$this->argument('feature')}\" — treated as inactive.");

            return self::SUCCESS;
        }

        $this->table(['feature_key', 'is_active', 'expires_at', 'note', 'currently active?'], [[
            $row->feature_key,
            $row->is_active ? 'yes' : 'no',
            $row->expires_at?->toDateString() ?? 'never',
            $row->note ?? '',
            $license->isActive($row->feature_key) ? 'YES' : 'NO',
        ]]);

        return self::SUCCESS;
    }
}
