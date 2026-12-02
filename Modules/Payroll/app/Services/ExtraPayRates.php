<?php

namespace Modules\Payroll\Services;

use Modules\Foundation\Services\SettingService;
use Modules\Payroll\Models\StaffExtraPayment;

/**
 * What the school pays for each kind of extra work — the "rate card".
 *
 * Stored in the shared settings table (group "payroll", keys payroll.extra_rate.*) the way the other modules keep
 * their configurable values. A rate of 0 means "not paid": nothing is raised for that kind of work.
 */
class ExtraPayRates
{
    public const GROUP = 'payroll';

    /** Settings key => [kind it prices, unit]. One screen field each. */
    public const RATES = [
        'exam_duty_invigilator' => ['kind' => StaffExtraPayment::KIND_EXAM_DUTY, 'unit' => 'shift'],
        'exam_duty_chief' => ['kind' => StaffExtraPayment::KIND_EXAM_DUTY, 'unit' => 'shift'],
        'proxy_class' => ['kind' => StaffExtraPayment::KIND_PROXY_CLASS, 'unit' => 'period'],
        'notebook_check' => ['kind' => StaffExtraPayment::KIND_NOTEBOOK_CHECK, 'unit' => 'basis'],
        'extra_class' => ['kind' => StaffExtraPayment::KIND_EXTRA_CLASS, 'unit' => 'hour'],
        'overtime' => ['kind' => StaffExtraPayment::KIND_OVERTIME, 'unit' => 'hour'],
    ];

    /** Largest rate the screen accepts (the stored column is decimal(12,2)). */
    public const MAX_RATE = 9999999.99;

    public const BASIS_RECORD = 'record';

    public const BASIS_STUDENT = 'student';

    public function __construct(private readonly SettingService $settings) {}

    private function key(string $name): string
    {
        return 'payroll.extra_rate.'.$name;
    }

    /** @return array<string, float> every rate by name, 0 when never set */
    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::RATES) as $name) {
            $out[$name] = round((float) $this->settings->get($this->key($name), 0), 2);
        }

        return $out;
    }

    /** "record" = pay once per notebook-check entry; "student" = pay per notebook counted in it. */
    public function notebookBasis(): string
    {
        $basis = $this->settings->get('payroll.notebook_check_basis', self::BASIS_RECORD);

        return $basis === self::BASIS_STUDENT ? self::BASIS_STUDENT : self::BASIS_RECORD;
    }

    /** The rate for a kind of work (and, for exam duty, the role). 0 = not paid. */
    public function rateFor(string $kind, ?string $role = null): float
    {
        $name = match ($kind) {
            StaffExtraPayment::KIND_EXAM_DUTY => $role === 'chief_invigilator' ? 'exam_duty_chief' : 'exam_duty_invigilator',
            StaffExtraPayment::KIND_PROXY_CLASS => 'proxy_class',
            StaffExtraPayment::KIND_NOTEBOOK_CHECK => 'notebook_check',
            StaffExtraPayment::KIND_EXTRA_CLASS => 'extra_class',
            StaffExtraPayment::KIND_OVERTIME => 'overtime',
            default => null, // a bonus / "other" has no rate: the amount is typed in
        };

        return $name ? round((float) $this->settings->get($this->key($name), 0), 2) : 0.0;
    }

    /** @param array<string, mixed> $values rate name => amount, plus notebook_basis */
    public function save(array $values): void
    {
        foreach (array_keys(self::RATES) as $name) {
            if (array_key_exists($name, $values)) {
                $this->settings->set($this->key($name), round((float) $values[$name], 2), 'string', self::GROUP);
            }
        }

        if (array_key_exists('notebook_basis', $values)) {
            $basis = $values['notebook_basis'] === self::BASIS_STUDENT ? self::BASIS_STUDENT : self::BASIS_RECORD;
            $this->settings->set('payroll.notebook_check_basis', $basis, 'string', self::GROUP);
        }
    }
}
