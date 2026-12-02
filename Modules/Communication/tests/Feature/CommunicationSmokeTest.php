<?php

namespace Modules\Communication\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Communication\Models\Event;
use Modules\Communication\Models\Notice;
use Tests\TestCase;

/** Every page of the module opens (a Blade typo is otherwise invisible until someone clicks into it). */
class CommunicationSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_every_page_renders_empty_and_with_data(): void
    {
        foreach ([1, 2] as $round) {
            if ($round === 2) {
                Notice::create(['title' => 'Holiday', 'notice_date' => now()->toDateString(), 'audiences' => ['all'], 'is_published' => true]);
                Event::create(['title' => 'Sports day', 'start_date' => now()->addWeek()->toDateString()]);
            }

            $this->get(route('communication.board.index'))->assertOk();
            $this->get(route('communication.notices.index'))->assertOk();
            $this->get(route('communication.notices.index', ['trashed' => 1]))->assertOk();
            $this->get(route('communication.notices.create'))->assertOk();
            $this->get(route('communication.events.index'))->assertOk();
            $this->get(route('communication.events.index', ['trashed' => 1]))->assertOk();
            $this->get(route('communication.events.create'))->assertOk();
        }

        $notice = Notice::first();
        $event = Event::first();

        $this->get(route('communication.notices.show', $notice))->assertOk()->assertSee('Holiday');
        $this->get(route('communication.notices.edit', $notice))->assertOk()->assertSee('Holiday');
        $this->get(route('communication.events.show', $event))->assertOk()->assertSee('Sports day');
        $this->get(route('communication.events.edit', $event))->assertOk()->assertSee('Sports day');
        $this->get(route('communication.board.index'))->assertOk()->assertSee('Holiday')->assertSee('Sports day');
    }
}
