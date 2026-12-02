<?php

namespace Modules\Fees\Services;

use Modules\Fees\Models\FeeMaster;
use Modules\Foundation\Services\SettingService;

/**
 * School-wide switches that change how fees are worked out ("Fee rules" screen).
 *
 * Stored in the shared settings table (group "fees") the way the other modules keep their configurable
 * values (see Payroll's ExtraPayRates).
 *
 * `fees.auto_late_fine` — Automatic late fines. OFF by default: nobody is fined automatically; a fine is
 * imposed on specific students (Student fines). ON: an unpaid fee past its due date is fined by the
 * late-fine setting on its fee structure, as it always used to be. Switching it only changes what is
 * CALCULATED and SHOWN — the late-fine settings saved on fee structures and every fine already collected
 * are never touched, so flipping it back restores the old behaviour exactly.
 */
class FeeRules
{
    public const GROUP = 'fees';

    public const AUTO_LATE_FINE = 'fees.auto_late_fine';

    public function __construct(private readonly SettingService $settings) {}

    public function autoLateFine(): bool
    {
        return (bool) $this->settings->get(self::AUTO_LATE_FINE, false);
    }

    public function setAutoLateFine(bool $on): void
    {
        $this->settings->set(self::AUTO_LATE_FINE, $on, 'bool', self::GROUP);
    }

    /** How many fee structures carry a late-fine setting (kept while the switch is off, charged only while it is on). */
    public function structuresWithStoredFine(): int
    {
        return FeeMaster::query()->where('fine_type', '!=', 'none')->count();
    }
}
