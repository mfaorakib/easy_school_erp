<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** lang/{en,bn,ar}/p12.php: same keys in all three, real translations, placeholders kept, and every key the code uses exists. */
class P12LangTest extends TestCase
{
    /** @return array<string,string> */
    private function lines(string $locale): array
    {
        return require base_path("lang/{$locale}/p12.php");
    }

    public function test_the_three_languages_have_identical_keys_and_real_translations(): void
    {
        $en = $this->lines('en');
        $bn = $this->lines('bn');
        $ar = $this->lines('ar');

        $this->assertNotEmpty($en);
        $this->assertSame(array_keys($en), array_keys($bn));
        $this->assertSame(array_keys($en), array_keys($ar));

        foreach (['bn' => $bn, 'ar' => $ar] as $code => $lines) {
            foreach ($lines as $key => $text) {
                $this->assertNotSame('', trim($text), "{$code}.{$key} is empty");
                $this->assertNotSame($en[$key], $text, "{$code}.{$key} was left in English");

                preg_match_all('/:[a-z_]+/', $en[$key], $want);
                foreach ($want[0] as $placeholder) {
                    $this->assertStringContainsString($placeholder, $text, "{$code}.{$key} lost {$placeholder}");
                }
            }
        }

        // Bengali text contains Bengali letters, Arabic text Arabic letters (not transliterated English).
        foreach ($bn as $key => $text) {
            $this->assertMatchesRegularExpression('/\p{Bengali}/u', $text, "bn.{$key} has no Bengali");
        }
        foreach ($ar as $key => $text) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $text, "ar.{$key} has no Arabic");
        }
    }

    public function test_every_p12_key_used_in_the_code_exists_and_none_is_left_unused(): void
    {
        $en = $this->lines('en');
        $used = [];

        $roots = [base_path('Modules'), base_path('app'), base_path('resources')];
        foreach ($roots as $root) {
            foreach (File::allFiles($root) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/') || ! preg_match('/\.(php|blade\.php)$/', $path)) {
                    continue;
                }
                if (preg_match_all('/(?:__|trans|trans_choice)\(\s*[\'"]p12\.([a-z0-9_]+)[\'"]/', file_get_contents($path), $m)) {
                    foreach ($m[1] as $key) {
                        $used[$key][] = $path;
                    }
                }
            }
        }

        $this->assertNotEmpty($used);
        foreach ($used as $key => $where) {
            $this->assertArrayHasKey($key, $en, "p12.{$key} is used in {$where[0]} but missing from lang/en/p12.php");
        }
        foreach (array_keys($en) as $key) {
            $this->assertArrayHasKey($key, $used, "p12.{$key} is defined but never used");
        }
    }
}
