<?php

namespace Modules\Builder\Tests\Feature;

use Modules\Builder\Support\RichText;
use Tests\TestCase;

/**
 * The Builder's rich-text cleaner.
 *
 * Besides stripping scripting (see RichTextSanitizerTest for the original
 * vectors), it has to be repeatable - the editor re-submits whatever it was
 * given, and a cleaner that re-escapes its own output corrupted every link
 * with a query string a little more on each save - and it must stay fast on
 * hostile input.
 */
class RichTextTest extends TestCase
{
    public static function dangerousMarkup(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>', 'alert'],
            'event handler' => ['<p onclick="alert(1)">x</p>', 'onclick'],
            'javascript url' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
            'entity-hidden protocol' => ['<a href="java&#09;script:alert(1)">x</a>', 'script:'],
            'named entity protocol' => ['<a href="javascript&colon;alert(1)">x</a>', 'javascript'],
            'tab entity protocol' => ['<a href="&Tab;javascript:alert(1)">x</a>', 'javascript'],
            'mixed case protocol' => ['<a href=" JaVaScRiPt:alert(1)">x</a>', 'script:'],
            'img onerror' => ['<img src=x onerror=alert(1)>', 'onerror'],
            'iframe' => ['<iframe src="//evil"></iframe>', 'iframe'],
            'iframe javascript src' => ['<iframe src="javascript:alert(1)"></iframe>', 'javascript'],
            'svg onload' => ['<svg onload=alert(1)></svg>', 'onload'],
            'style expression' => ['<div style="background:url(javascript:x)">y</div>', 'javascript'],
            'details ontoggle' => ['<details open ontoggle=alert(1)>x</details>', 'ontoggle'],
            'split tag' => ['<scr<script></script>ipt>alert(1)</scr<script></script>ipt>', '<script'],
            'nested angle' => ['<<script>script>alert(1)//<</script>/script>', '<script'],
            'data html link' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', 'data:text'],
            'svg data image' => ['<img src="data:image/svg+xml;base64,PHN2Zz4=">', 'svg+xml'],
            'vbscript' => ['<a href="vbscript:msgbox(1)">x</a>', 'vbscript'],
            'attribute breakout' => ['<a href="x" title=\'"><img src=x onerror=alert(1)>\'>y</a>', '<img src=x'],
            'positioned overlay' => ['<div style="position:fixed;inset:0">x</div>', 'position'],
        ];
    }

    /** @dataProvider dangerousMarkup */
    public function test_it_strips_scripting($input, $needle): void
    {
        $this->assertStringNotContainsStringIgnoringCase($needle, RichText::clean($input));
    }

    /** @dataProvider dangerousMarkup */
    public function test_cleaning_is_repeatable_for_hostile_input($input): void
    {
        $once = RichText::clean($input);

        $this->assertSame($once, RichText::clean($once));
    }

    public function test_it_keeps_ordinary_formatting(): void
    {
        $html = '<p>Hello <b>world</b></p><ul><li>এক</li></ul><blockquote>q</blockquote>';

        $this->assertSame($html, RichText::clean($html));
    }

    public function test_it_keeps_real_links_and_inline_images(): void
    {
        $clean = RichText::clean('<a href="https://example.com">go</a><a href="mailto:a@b.test">m</a><a href="/p/about">r</a><img src="data:image/png;base64,AAA">');

        $this->assertStringContainsString('https://example.com', $clean);
        $this->assertStringContainsString('mailto:a@b.test', $clean);
        $this->assertStringContainsString('href="/p/about"', $clean);
        $this->assertStringContainsString('data:image/png;base64,AAA', $clean);
    }

    public function test_a_link_with_a_query_string_survives_repeated_saves_unchanged(): void
    {
        // The editor serialises & in an attribute as &amp; - exactly this input.
        $submitted = '<p>See <a href="https://example.com/?a=1&amp;b=2">this</a> &amp; that</p>';

        $first = RichText::clean($submitted);
        $second = RichText::clean($first);
        $third = RichText::clean($second);

        $this->assertSame($submitted, $first);
        $this->assertSame($first, $second);
        $this->assertSame($first, $third);
        $this->assertStringNotContainsString('&amp;amp;', $third);
    }

    public function test_a_bare_ampersand_in_a_url_is_encoded_once(): void
    {
        $clean = RichText::clean('<a href="https://x.test/?a=1&b=2">u</a>');

        $this->assertStringContainsString('href="https://x.test/?a=1&amp;b=2"', $clean);
        $this->assertSame($clean, RichText::clean($clean));
    }

    public function test_it_is_repeatable_across_random_markup(): void
    {
        $pieces = ['<p>', '</p>', '<a href="', '">', '"', "'", '<script>', '</script>', '<img src=', ' onerror=', 'alert(1)',
            'javascript:', '&amp;', '&', '&#106;', '&Tab;', '<', '>', ' ', 'x', 'https://a.test/?q=1&b=2', '<b>', '</b>',
            '<style>', '<svg', ' onload=', '/>', '<iframe ', "\n", '<!--', '-->', '<scr', 'ipt>', '=', '&lt;', 'বাংলা'];

        mt_srand(2024);

        for ($i = 0; $i < 1500; $i++) {
            $input = '';

            for ($j = mt_rand(1, 14); $j > 0; $j--) {
                $input .= $pieces[mt_rand(0, count($pieces) - 1)];
            }

            $once = RichText::clean($input);

            $this->assertSame($once, RichText::clean($once), 'Not repeatable for: '.json_encode($input));
        }
    }

    public function test_unclosed_elements_are_removed_in_linear_time(): void
    {
        // 60,000 unclosed openers used to cost tens of seconds (a regex rescanning
        // to the end of the input for each one).
        $start = microtime(true);

        $this->assertSame('', RichText::clean(str_repeat('<script>', 60000)));
        $this->assertSame('', RichText::clean(str_repeat('<style ', 60000).'<p>after</p>'));

        $this->assertLessThan(2.0, microtime(true) - $start);
    }

    public function test_a_large_ordinary_document_is_cleaned_quickly_and_untouched(): void
    {
        $html = str_repeat('<p>Hello <b>world</b> and <a href="https://x.test/?a=1&amp;b=2">link</a></p>', 20000);

        $start = microtime(true);
        $clean = RichText::clean($html);

        $this->assertSame($html, $clean);
        $this->assertLessThan(2.0, microtime(true) - $start);
    }

    public function test_empty_and_whitespace_only_input_become_empty(): void
    {
        $this->assertSame('', RichText::clean(null));
        $this->assertSame('', RichText::clean('   '));
        $this->assertSame('', RichText::clean("\n<script>x</script>\n"));
    }
}
