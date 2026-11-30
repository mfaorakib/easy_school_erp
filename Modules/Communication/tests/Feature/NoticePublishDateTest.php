<?php

namespace Modules\Communication\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Communication\Models\Notice;
use Tests\TestCase;

/**
 * Notice board.
 *
 * Found in the browser: a notice with a publish date of next January showed
 * on the student, guardian and teacher boards on the day it was written.
 */
class NoticePublishDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function notice(string $title, ?string $publishOn, bool $published = true): Notice
    {
        return Notice::create([
            'title' => $title, 'notice_date' => now()->toDateString(), 'publish_date' => $publishOn,
            'audiences' => ['all'], 'is_published' => $published,
        ]);
    }

    public function test_only_notices_that_are_on_and_due_are_live(): void
    {
        $this->notice('past', now()->subDay()->toDateString());
        $this->notice('today', now()->toDateString());
        $this->notice('no date', null);
        $this->notice('future', now()->addDay()->toDateString());
        $this->notice('draft', now()->subDay()->toDateString(), false);

        $this->assertEqualsCanonicalizing(['past', 'today', 'no date'], Notice::published()->pluck('title')->all());
    }

    public function test_the_notice_board_does_not_show_a_future_notice(): void
    {
        $this->notice('Visible now', now()->toDateString());
        $this->notice('Next year', now()->addYear()->toDateString());

        $this->actingAsRole('teacher')->givePermissionTo('communication.view');

        $this->get('/communication/board')->assertSee('Visible now')->assertDontSee('Next year');
    }

    public function test_a_future_notice_is_hidden_from_a_guardian(): void
    {
        $this->notice('Visible now', now()->toDateString());
        $this->notice('Next year', now()->addYear()->toDateString());

        $this->actingAsRole('parent');

        $this->get('/portal/notices')->assertSee('Visible now')->assertDontSee('Next year');
    }
}
