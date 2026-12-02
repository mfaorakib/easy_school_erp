<?php

namespace Modules\Settings\Tests\Feature;

use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Roles seeded and a super-admin signed in: every Settings route is gated on a permission. */
abstract class SettingsTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        School::flush(); // the school name is memoised in a static that survives between tests
    }
}
