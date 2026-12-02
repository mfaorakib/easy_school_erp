<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Support\Arr;
use Modules\Examination\Models\ExamDuty;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\ExtraPayRates;
use Tests\TestCase;

/** The p8 language group (exam duty roster + extra-duty pay): same keys and placeholders in en / bn / ar, and every key the code uses exists. */
class ExtraPayLangTest extends TestCase
{
    private const LOCALES = ['en', 'bn', 'ar'];

    /** @return array<string, string> */
    private function strings(string $locale): array
    {
        return Arr::dot(require base_path("lang/$locale/p8.php"));
    }

    public function test_the_three_languages_have_identical_keys(): void
    {
        $en = array_keys($this->strings('en'));

        foreach (['bn', 'ar'] as $locale) {
            $other = array_keys($this->strings($locale));
            $this->assertSame([], array_values(array_diff($en, $other)), "$locale is missing keys");
            $this->assertSame([], array_values(array_diff($other, $en)), "$locale has extra keys");
        }
    }

    public function test_placeholders_match_and_nothing_is_left_untranslated(): void
    {
        $en = $this->strings('en');

        foreach (['bn', 'ar'] as $locale) {
            foreach ($this->strings($locale) as $key => $text) {
                preg_match_all('/:[a-z_]+/', $en[$key], $a);
                preg_match_all('/:[a-z_]+/', $text, $b);
                sort($a[0]);
                sort($b[0]);
                $this->assertSame($a[0], $b[0], "$locale.$key placeholders differ");
                $this->assertNotSame('', trim($text), "$locale.$key is empty");
            }
        }

        // A translation identical to the English one is a copy, not a translation (short technical words aside).
        foreach (['bn', 'ar'] as $locale) {
            $same = array_keys(array_filter($this->strings($locale), fn ($t, $k) => $t === $en[$k] && mb_strlen($t) > 12, ARRAY_FILTER_USE_BOTH));
            $this->assertSame([], $same, "$locale left English text in: ".implode(', ', $same));
        }
    }

    public function test_every_key_the_code_uses_exists(): void
    {
        $en = $this->strings('en');
        $root = base_path();
        $files = array_merge(
            glob($root.'/Modules/Examination/resources/views/duties/*.php') ?: [],
            glob($root.'/Modules/Examination/app/Http/Controllers/ExamDuty*.php') ?: [],
            [$root.'/Modules/Examination/app/Services/ExamDutyService.php'],
            glob($root.'/Modules/Payroll/resources/views/extras/*.php') ?: [],
            glob($root.'/Modules/Payroll/app/Http/Controllers/Extra*.php') ?: [],
            glob($root.'/Modules/Payroll/app/Services/Extra*.php') ?: [],
            [$root.'/Modules/Payroll/app/Support/ExtraPayHooks.php', $root.'/app/Support/SidebarNav.php'],
        );

        $missing = [];
        foreach ($files as $file) {
            $code = file_get_contents($file);
            preg_match_all("/p8\\.([A-Za-z0-9_]+)'(\\s*\\.)?/", $code, $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                if (empty($hit[2]) && ! array_key_exists($hit[1], $en)) {
                    $missing[] = basename($file).': '.$hit[1];
                }
            }
        }
        $this->assertSame([], $missing);

        // The keys built at run time: one per status / role / kind / rate.
        $families = [
            'status_' => [...ExamDuty::STATUSES, ...StaffExtraPayment::STATUSES],
            'role_' => ExamDuty::ROLES,
            'kind_' => StaffExtraPayment::KINDS,
            'line_' => StaffExtraPayment::KINDS,
            'source_' => StaffExtraPayment::KINDS,
            'rate_' => array_keys(ExtraPayRates::RATES),
            'rate_unit_' => array_keys(ExtraPayRates::RATES),
            'mark_' => ['attended', 'absent', 'cancelled', 'assigned'],
            'confirm_' => ['absent', 'cancelled'],
        ];
        foreach ($families as $prefix => $names) {
            foreach ($names as $name) {
                $this->assertArrayHasKey($prefix.$name, $en, "missing p8.$prefix$name");
            }
        }
    }
}
