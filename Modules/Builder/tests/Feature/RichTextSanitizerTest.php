<?php

namespace Modules\Builder\Tests\Feature;

use App\Support\RichTextSanitizer;
use Tests\TestCase;

/**
 * The public site renders CMS block bodies unescaped, so whoever can edit a
 * page could otherwise leave a script on the school's homepage that runs in
 * every visitor's browser — including an admin's, whose session is then worth
 * stealing. Page editing is already admin-only; this is the second lock.
 */
class RichTextSanitizerTest extends TestCase
{
    public static function dangerousMarkup(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>', 'alert'],
            'event handler' => ['<p onclick="alert(1)">x</p>', 'onclick'],
            'javascript url' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
            'entity-hidden protocol' => ['<a href="java&#09;script:alert(1)">x</a>', 'script:'],
            'img onerror' => ['<img src=x onerror=alert(1)>', 'onerror'],
            'iframe' => ['<iframe src="//evil"></iframe>', 'iframe'],
            'style expression' => ['<div style="background:url(javascript:x)">y</div>', 'javascript'],
        ];
    }

    /** @dataProvider dangerousMarkup */
    public function test_it_strips_scripting($input, $needle): void
    {
        $this->assertStringNotContainsString($needle, RichTextSanitizer::clean($input));
    }

    public function test_it_keeps_ordinary_formatting(): void
    {
        $html = '<p>Hello <b>world</b></p><ul><li>এক</li></ul>';

        $this->assertSame($html, RichTextSanitizer::clean($html));
    }

    public function test_it_keeps_real_links_and_inline_images(): void
    {
        $clean = RichTextSanitizer::clean(
            '<a href="https://example.com">go</a><img src="data:image/png;base64,AAA">'
        );

        $this->assertStringContainsString('https://example.com', $clean);
        $this->assertStringContainsString('data:image/png;base64,AAA', $clean);
    }

    public function test_it_handles_empty_input(): void
    {
        $this->assertSame('', RichTextSanitizer::clean(null));
        $this->assertSame('', RichTextSanitizer::clean('   '));
    }
}
