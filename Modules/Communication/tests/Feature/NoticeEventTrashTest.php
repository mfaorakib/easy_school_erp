<?php

namespace Modules\Communication\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Communication\Models\Event;
use Modules\Communication\Models\Notice;
use Tests\TestCase;

/**
 * Notices and events follow the system-wide trash contract: delete -> Trash tab ->
 * restore -> delete forever, bulk actions, search + serial numbers, and permissions.
 * (Same shape as Modules/Fees FeeGroupTrashTest.)
 */
class NoticeEventTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function notice(string $title = 'Zebra notice'): Notice
    {
        return Notice::create(['title' => $title, 'notice_date' => now()->toDateString(), 'audiences' => ['all'], 'is_published' => true]);
    }

    private function event(string $title = 'Zebra event', ?string $on = null): Event
    {
        return Event::create(['title' => $title, 'start_date' => $on ?? now()->addDay()->toDateString()]);
    }

    public function test_notice_lifecycle(): void
    {
        $n = $this->notice();

        $this->delete(route('communication.notices.destroy', $n))->assertRedirect();
        $this->assertSoftDeleted($n);
        $this->get(route('communication.notices.index'))->assertViewHas('notices', fn ($p) => $p->total() === 0);
        $this->get(route('communication.notices.index', ['trashed' => 1]))->assertViewHas('notices', fn ($p) => $p->total() === 1 && $p->first()->is($n));

        $this->post(route('communication.notices.restore', $n->id))->assertRedirect();
        $this->assertNotSoftDeleted($n);

        $this->delete(route('communication.notices.force', $n->id))->assertSessionHas('error'); // a live row is never forced
        $n->delete();
        $this->delete(route('communication.notices.force', $n->id))->assertSessionHas('status');
        $this->assertNull(Notice::withTrashed()->find($n->id));
    }

    public function test_event_lifecycle(): void
    {
        $e = $this->event();

        $this->delete(route('communication.events.destroy', $e))->assertRedirect();
        $this->assertSoftDeleted($e);
        $this->get(route('communication.events.index', ['trashed' => 1]))->assertViewHas('events', fn ($p) => $p->total() === 1);

        $this->post(route('communication.events.restore', $e->id))->assertRedirect();
        $this->assertNotSoftDeleted($e);

        $e->delete();
        $this->delete(route('communication.events.force', $e->id))->assertSessionHas('status');
        $this->assertNull(Event::withTrashed()->find($e->id));
    }

    public function test_bulk_actions(): void
    {
        $a = $this->notice('A');
        $b = $this->notice('B');

        $this->post(route('communication.notices.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('communication.notices.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('communication.notices.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(Notice::withTrashed()->find($b->id));

        $this->post(route('communication.events.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_lists_are_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $this->notice(sprintf('Notice %02d', $i));
            $this->event(sprintf('Event %02d', $i), now()->addDays($i)->toDateString());
        }

        $this->get(route('communication.notices.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–20 of 25');

        $this->get(route('communication.notices.index', ['q' => 'Notice 07']))
            ->assertOk()->assertSee('Notice 07')->assertDontSee('Notice 08');

        $this->get(route('communication.events.index', ['per_page' => 10, 'page' => 3]))
            ->assertOk()->assertSee('Showing 21–25 of 25');
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        $n = $this->notice();
        $e = $this->event();
        $this->actingAsRole('teacher'); // has communication.view only

        $this->get(route('communication.notices.index'))->assertForbidden();
        $this->delete(route('communication.notices.destroy', $n))->assertForbidden();
        $this->post(route('communication.notices.restore', $n->id))->assertForbidden();
        $this->delete(route('communication.notices.force', $n->id))->assertForbidden();
        $this->post(route('communication.notices.bulk'), ['action' => 'delete', 'ids' => [$n->id]])->assertForbidden();
        $this->delete(route('communication.events.destroy', $e))->assertForbidden();
        $this->post(route('communication.events.bulk'), ['action' => 'delete', 'ids' => [$e->id]])->assertForbidden();
    }

    /** EV-1: an event with the same title on the same day is a double entry. */
    public function test_an_exact_duplicate_event_is_refused_but_a_different_day_is_fine(): void
    {
        $day = now()->addWeek()->toDateString();
        $this->event('Annual day', $day);

        $this->post(route('communication.events.store'), ['title' => 'Annual day', 'start_date' => $day])->assertSessionHasErrors('title');
        $this->assertSame(1, Event::where('title', 'Annual day')->count());

        $this->post(route('communication.events.store'), ['title' => 'Annual day', 'start_date' => now()->addWeeks(2)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(2, Event::where('title', 'Annual day')->count());

        // Editing an event without changing its title/date is not a duplicate of itself.
        $existing = Event::where('title', 'Annual day')->first();
        $this->put(route('communication.events.update', $existing), ['title' => 'Annual day', 'start_date' => $existing->start_date->toDateString(), 'location' => 'Hall'])
            ->assertSessionHasNoErrors();
    }

    /** VAL-1: dates have a sane range, text a length. */
    public function test_dates_and_lengths_are_bounded(): void
    {
        $this->post(route('communication.events.store'), ['title' => 'Far', 'start_date' => '9999-12-31'])->assertSessionHasErrors('start_date');
        $this->post(route('communication.events.store'), ['title' => 'Old', 'start_date' => '1900-01-01'])->assertSessionHasErrors('start_date');
        $this->post(route('communication.events.store'), ['title' => 'Backwards', 'start_date' => '2030-01-10', 'end_date' => '2030-01-01'])->assertSessionHasErrors('end_date');
        $this->post(route('communication.events.store'), ['title' => 'Long', 'start_date' => '2030-01-10', 'description' => str_repeat('x', 5001)])->assertSessionHasErrors('description');

        $this->post(route('communication.notices.store'), ['title' => 'N', 'notice_date' => '9999-01-01', 'audiences' => ['all']])->assertSessionHasErrors('notice_date');
        $this->post(route('communication.notices.store'), ['title' => 'N', 'notice_date' => '2030-01-01', 'publish_date' => '0001-01-01', 'audiences' => ['all']])->assertSessionHasErrors('publish_date');
        $this->post(route('communication.notices.store'), ['title' => 'N', 'notice_date' => '2030-01-01', 'audiences' => ['all'], 'description' => str_repeat('x', 10001)])->assertSessionHasErrors('description');
    }

    public function test_a_notice_can_be_created_edited_and_unpublished(): void
    {
        $this->post(route('communication.notices.store'), [
            'title' => 'Exam routine', 'notice_date' => '2030-03-01', 'audiences' => ['student', 'parent'], 'is_published' => '1',
        ])->assertSessionHasNoErrors();

        $notice = Notice::where('title', 'Exam routine')->firstOrFail();
        $this->assertTrue($notice->is_published);
        $this->assertSame(['student', 'parent'], $notice->audiences);

        $this->put(route('communication.notices.update', $notice), [
            'title' => 'Exam routine', 'notice_date' => '2030-03-01', 'audiences' => ['all'], 'is_published' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($notice->fresh()->is_published);
    }
}
