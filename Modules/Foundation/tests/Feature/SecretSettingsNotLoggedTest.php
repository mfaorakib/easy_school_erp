<?php

namespace Modules\Foundation\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Models\ActivityLog;
use Modules\Settings\Services\SettingsService;
use Tests\TestCase;

/**
 * Saving an API key or a mail password wrote the new secret, in plain text, into
 * the Activity Log - readable by anyone allowed to open it.
 */
class SecretSettingsNotLoggedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_credential_is_never_copied_into_the_activity_log(): void
    {
        $settings = app(SettingsService::class);

        $settings->setMany(['qb_gemini_api_key' => 'first-secret-value'], 'question_bank');
        $settings->setMany(['qb_gemini_api_key' => 'second-secret-value'], 'question_bank');
        $settings->setMany(['mail_password' => 'hunter2-hunter2'], 'mail');

        $logged = ActivityLog::query()->get()->map(fn ($log) => json_encode($log->properties).$log->description)->implode(' ');

        $this->assertStringNotContainsString('first-secret-value', $logged);
        $this->assertStringNotContainsString('second-secret-value', $logged);
        $this->assertStringNotContainsString('hunter2', $logged);
    }

    public function test_an_ordinary_setting_is_still_logged_with_its_value(): void
    {
        $settings = app(SettingsService::class);

        $settings->setMany(['school_motto' => 'Old motto'], 'general');
        $settings->setMany(['school_motto' => 'New motto'], 'general');

        $this->assertStringContainsString('New motto', ActivityLog::query()->get()->map(fn ($log) => json_encode($log->properties))->implode(' '));
    }
}
