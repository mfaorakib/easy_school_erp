<?php

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard shortcuts. A teacher used to see New Admission / Collect Fee /
 * Add Notice / New Enquiry, and every one of them ended in a 403 page. Each is
 * now shown only to someone who can open its target.
 */
class QuickActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    public function test_a_teacher_is_not_offered_shortcuts_they_cannot_open(): void
    {
        $this->actingAsRole('teacher');

        $this->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Collect Fee')
            ->assertDontSee('New Admission')
            ->assertDontSee('New Enquiry');
    }

    public function test_the_super_admin_still_sees_every_shortcut(): void
    {
        $this->actingAsRole('super-admin');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Collect Fee')
            ->assertSee('New Admission')
            ->assertSee('Add Notice')
            ->assertSee('New Enquiry');
    }
}
