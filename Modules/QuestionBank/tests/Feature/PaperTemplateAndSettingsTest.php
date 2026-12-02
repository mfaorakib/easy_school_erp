<?php

namespace Modules\QuestionBank\Tests\Feature;

use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPaperTemplate;
use Modules\QuestionBank\Tests\QuestionBankTestCase;
use Modules\Settings\Services\SettingsService;

/**
 * The paper design form (its accent colour is printed straight into the
 * paper's CSS) and the AI settings form (its API key is a credential).
 */
class PaperTemplateAndSettingsTest extends QuestionBankTestCase
{
    private function design(array $overrides = []): array
    {
        return $overrides + ['accent_color' => '#112233', 'font_family' => 'serif', 'columns' => 2];
    }

    // -------------------------------------------------------------- design

    public function test_an_accent_colour_that_is_not_hex_is_rejected(): void
    {
        foreach (['red;}x{', 'red', '#12', '#12345', '#1234567', '#gggggg', '112233', 'url(x)', '#123456;}'] as $bad) {
            $this->put('/question-bank/paper-template', $this->design(['accent_color' => $bad]))
                ->assertSessionHasErrors('accent_color');
        }

        $this->assertNotSame('red;}x{', QbPaperTemplate::current()->accent_color);
    }

    public function test_a_hex_accent_colour_is_stored_normalised(): void
    {
        $this->put('/question-bank/paper-template', $this->design(['accent_color' => '#ABCDEF']))->assertSessionHasNoErrors();
        $this->assertSame('#abcdef', QbPaperTemplate::current()->accent_color);

        $this->put('/question-bank/paper-template', $this->design(['accent_color' => '#F0a']))->assertSessionHasNoErrors();
        $this->assertSame('#ff00aa', QbPaperTemplate::current()->accent_color);

        $this->put('/question-bank/paper-template', $this->design(['accent_color' => '']))->assertSessionHasNoErrors();
        $this->assertSame('#4f46e5', QbPaperTemplate::current()->accent_color);
    }

    public function test_the_preview_applies_the_same_colour_rule(): void
    {
        $this->post('/question-bank/paper-template/preview', $this->design(['accent_color' => 'red;}x{']))
            ->assertSessionHasErrors('accent_color');

        $response = $this->post('/question-bank/paper-template/preview', $this->design(['accent_color' => '#0a0']))->assertOk();
        $this->assertStringContainsString('#00aa00', $response->getContent());
    }

    public function test_a_hostile_colour_already_in_the_database_never_reaches_the_printed_css(): void
    {
        QbPaperTemplate::current()->forceFill(['accent_color' => 'red;}x{'])->save();

        $paper = QbPaper::create($this->paperPost() + ['exam_date' => null]);
        $html = $this->get("/question-bank/papers/{$paper->id}/print")->assertOk()->getContent();

        $this->assertStringNotContainsString('red;}x{', $html);
        $this->assertStringContainsString('#4f46e5', $html);
    }

    public function test_an_emptied_font_select_falls_back_instead_of_a_500(): void
    {
        $this->put('/question-bank/paper-template', $this->design(['font_family' => '']))->assertSessionHasNoErrors();
        $this->assertSame('bangla', QbPaperTemplate::current()->font_family);

        $this->put('/question-bank/paper-template', $this->design(['font_family' => 'comic']))->assertSessionHasErrors('font_family');
        $this->put('/question-bank/paper-template', $this->design(['columns' => 3]))->assertSessionHasErrors('columns');
    }

    // ------------------------------------------------------------ settings

    private function saveSettings(array $overrides = [])
    {
        return $this->put('/question-bank/settings', $overrides + ['qb_gemini_model' => 'gemini-2.0-flash']);
    }

    private function storedKey(): string
    {
        return (string) app(SettingsService::class)->get('qb_gemini_api_key', '');
    }

    public function test_the_stored_api_key_is_never_written_into_the_page(): void
    {
        $this->saveSettings(['qb_gemini_api_key' => 'AIzaSECRETKEY123']);

        $html = $this->get('/question-bank/settings')->assertOk()->getContent();

        $this->assertStringNotContainsString('AIzaSECRETKEY123', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="qb_gemini_api_key"[^>]*value=""/', $html);
        $this->assertStringContainsString('saved', $html);
        $this->assertStringContainsString('name="remove_gemini_api_key"', $html);
    }

    public function test_there_is_no_remove_option_when_no_key_is_saved(): void
    {
        $html = $this->get('/question-bank/settings')->assertOk()->getContent();

        $this->assertStringNotContainsString('remove_gemini_api_key', $html);
    }

    public function test_leaving_the_key_blank_keeps_the_saved_one(): void
    {
        $this->saveSettings(['qb_gemini_api_key' => 'AIzaKEEPME']);

        $this->saveSettings(['qb_gemini_api_key' => '', 'qb_gemini_model' => 'gemini-2.5-pro'])->assertSessionHasNoErrors();

        $this->assertSame('AIzaKEEPME', $this->storedKey());
        $this->assertSame('gemini-2.5-pro', app(SettingsService::class)->get('qb_gemini_model'));
    }

    public function test_a_new_key_replaces_the_old_one(): void
    {
        $this->saveSettings(['qb_gemini_api_key' => 'AIzaOLD']);
        $this->saveSettings(['qb_gemini_api_key' => 'AIzaNEW']);

        $this->assertSame('AIzaNEW', $this->storedKey());
    }

    public function test_the_remove_box_clears_the_saved_key(): void
    {
        $this->saveSettings(['qb_gemini_api_key' => 'AIzaGONE']);

        $this->saveSettings(['qb_gemini_api_key' => '', 'remove_gemini_api_key' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('', $this->storedKey());
    }

    public function test_a_key_with_spaces_or_excess_length_is_rejected(): void
    {
        $this->saveSettings(['qb_gemini_api_key' => 'AIza has spaces'])->assertSessionHasErrors('qb_gemini_api_key');
        $this->saveSettings(['qb_gemini_api_key' => str_repeat('k', 256)])->assertSessionHasErrors('qb_gemini_api_key');
    }
}
