<?php

namespace Modules\QuestionBank\Console\Commands;

use Illuminate\Console\Command;
use Modules\QuestionBank\Services\LicenseService;

class DeactivateLicense extends Command
{
    protected $signature = 'license:deactivate {feature}';

    protected $description = 'Deactivate a licensed feature for this school (vendor-only)';

    public function handle(LicenseService $license): int
    {
        $license->deactivate($this->argument('feature'));
        $this->info("Deactivated \"{$this->argument('feature')}\".");

        return self::SUCCESS;
    }
}
