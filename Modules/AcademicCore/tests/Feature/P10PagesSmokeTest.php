<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\P10Fixtures;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/** Every page of the siblings / at-risk / timeline feature renders — on an EMPTY database too. */
class P10PagesSmokeTest extends TestCase
{
    use P10Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->shareErrors();
        $this->actingAsRole('super-admin');
    }

    /** @return list<string> */
    private function riskUrls(): array
    {
        return [
            route('academic.risk.index'),
            route('academic.risk.index', ['q' => 'x', 'flag' => 'fee_due', 'severity' => 'critical', 'class_id' => 1, 'section_id' => 1, 'per_page' => 50, 'page' => 3]),
            route('academic.risk.print'),
            route('academic.risk.export', 'csv'),
            route('academic.risk.export', 'excel'),
            route('academic.risk.export', 'pdf'),
            route('academic.risk.settings'),
        ];
    }

    public function test_every_at_risk_page_renders_on_an_empty_database(): void
    {
        $this->assertSame(0, \Modules\AcademicCore\Models\Student::count());

        foreach ($this->riskUrls() as $url) {
            $this->get($url)->assertOk();
        }
        $pdf = $this->get(route('academic.risk.print', ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get(route('academic.risk.index'))->assertSee(__('p10.none_at_risk'));
    }

    public function test_every_at_risk_page_renders_when_no_academic_year_is_active(): void
    {
        $student = $this->child('No Session');
        AcademicYear::query()->update(['is_active' => false]);
        \App\Core\Support\Context::flush();

        foreach ($this->riskUrls() as $url) {
            $this->get($url)->assertOk();
        }

        $this->assertIsArray(app(\Modules\AcademicCore\Services\StudentRiskService::class)->flagsFor($student));
    }

    public function test_every_page_renders_with_data_in_every_language(): void
    {
        $a = $this->child('Ayesha');
        $this->child('Bilal');
        $this->attend($a, str_repeat('P', 13).str_repeat('A', 7));
        $this->assignment(9000, $a);

        foreach (['en', 'bn', 'ar'] as $locale) {
            app()->setLocale($locale);

            foreach (array_merge($this->riskUrls(), [
                route('academic.students.family', $a),
                route('academic.students.family.print', $a),
                route('academic.students.timeline', $a),
                route('academic.students.timeline.print', $a),
                route('academic.students.timeline', ['student' => $a, 'tl_type' => 'fees', 'tl_year' => AcademicYear::current()->id, 'tl_from' => '2000-01-01', 'tl_to' => '2999-01-01', 'tl_page' => 9]),
            ]) as $url) {
                $this->get($url)->assertOk();
            }

            foreach (['risk', 'family', 'timeline'] as $partial) {
                $html = view('academiccore::students.profile.partials.'.$partial, ['student' => $a])->render();
                $this->assertNotSame('', trim($html), "{$partial} partial ({$locale})");
            }
        }
    }

    public function test_the_partials_are_reachable_under_the_short_academic_namespace_too(): void
    {
        $a = $this->child('Ayesha');

        foreach (['risk', 'family', 'timeline'] as $partial) {
            $this->assertTrue(view()->exists('academic::students.profile.partials.'.$partial));
        }
        $this->assertStringContainsString('p10-tl', view('academic::students.profile.partials.timeline', ['student' => $a])->render());
    }

    public function test_the_sidebar_links_to_the_at_risk_page_for_those_who_may_see_students(): void
    {
        $this->get(route('academic.risk.index'))->assertOk()->assertSee(route('academic.risk.index'), false);
    }

    public function test_the_three_languages_have_identical_keys_and_placeholders(): void
    {
        $load = fn (string $locale) => require base_path("lang/{$locale}/p10.php");
        [$en, $bn, $ar] = [$load('en'), $load('bn'), $load('ar')];

        $this->assertSame(array_keys($en), array_keys($bn), 'bn keys differ from en');
        $this->assertSame(array_keys($en), array_keys($ar), 'ar keys differ from en');

        $placeholders = fn (string $text) => collect(preg_match_all('/:([a-z_]+)/', $text, $m) ? $m[1] : [])->unique()->sort()->values()->all();
        foreach ($en as $key => $text) {
            $this->assertSame($placeholders($text), $placeholders($bn[$key]), "placeholders of p10.{$key} (bn)");
            $this->assertSame($placeholders($text), $placeholders($ar[$key]), "placeholders of p10.{$key} (ar)");
            $this->assertNotSame('', trim($bn[$key]));
            $this->assertNotSame('', trim($ar[$key]));
        }
    }

    public function test_every_p10_key_the_code_uses_exists(): void
    {
        $en = require base_path('lang/en/p10.php');
        $roots = [base_path('Modules/AcademicCore/app'), base_path('Modules/AcademicCore/resources/views'), base_path('app/Notifications')];
        $missing = [];

        foreach ($roots as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                if (! str_contains($source, "p10.")) {
                    continue;
                }
                // literal keys: __('p10.some_key'
                preg_match_all("/p10\.([a-z0-9_]+)'/", $source, $literal);
                foreach ($literal[1] as $key) {
                    if (str_ends_with($key, '_')) {
                        continue;                                  // a prefix (p10.flag_ + code): checked below
                    }
                    if (! array_key_exists($key, $en)) {
                        $missing[] = $file->getFilename().': p10.'.$key;
                    }
                }
                // prefixed keys: __('p10.flag_'.$code  -> every key with that prefix must exist for the known values
                preg_match_all("/p10\.([a-z0-9_]+_)'\s*\./", $source, $prefixed);
                foreach ($prefixed[1] as $prefix) {
                    if (count(array_filter(array_keys($en), fn ($k) => str_starts_with($k, $prefix))) === 0) {
                        $missing[] = $file->getFilename().': p10.'.$prefix.'*';
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'translation keys used but not defined in lang/en/p10.php');

        // The dynamic families are complete.
        foreach (\Modules\AcademicCore\Services\StudentRiskService::CODES as $code) {
            $this->assertArrayHasKey('flag_'.$code, $en);
        }
        foreach (array_keys(\Modules\AcademicCore\Services\StudentTimelineService::TYPES) as $type) {
            $this->assertArrayHasKey('type_'.$type, $en);
        }
        foreach (\Modules\AcademicCore\Support\RiskSettings::DEFAULTS as $name => $_) {
            $this->assertArrayHasKey('f_'.$name, $en);
        }
        foreach (\Modules\AcademicCore\Models\StudentMeeting::KINDS as $kind) {
            $this->assertArrayHasKey('meeting_kind_'.$kind, $en);
        }
        foreach (\Modules\AcademicCore\Models\StudentActivity::KINDS as $kind) {
            $this->assertArrayHasKey('activity_kind_'.$kind, $en);
        }
        foreach (\Modules\AcademicCore\Models\StudentActivity::LEVELS as $level) {
            $this->assertArrayHasKey('activity_level_'.$level, $en);
        }
    }
}
