<?php

namespace Modules\QuestionBank\Console\Commands;

use Illuminate\Console\Command;
use Modules\QuestionBank\Services\LicenseService;

class ActivateLicense extends Command
{
    protected $signature = 'license:activate {feature} {--until= : Expiry date, e.g. 2027-01-01 — omit for no expiry} {--note=}';

    protected $description = 'Activate a licensed feature for this school (vendor-only — not exposed in any admin screen)';

    public function handle(LicenseService $license): int
    {
        $license->activate($this->argument('feature'), $this->option('until'), $this->option('note'));

        $until = $this->option('until') ?: 'no expiry';
        $this->info("Activated \"{$this->argument('feature')}\" ({$until}).");

        return self::SUCCESS;
    }
}
