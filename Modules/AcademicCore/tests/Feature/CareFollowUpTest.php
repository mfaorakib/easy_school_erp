<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Notifications\StudentFollowUpDue;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use Tests\TestCase;

/** The "follow-ups due" list and the daily reminder to whoever recorded the meeting. */
class CareFollowUpTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->recorder = $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Follow Me');
    }

    private \App\Models\User $recorder;

    private function meeting(array $override = []): StudentMeeting
    {
        return $this->createCare('meetings', $this->student, $override + ['meeting_on' => now()->subDays(10)->toDateString()]);
    }

    public function test_the_due_list_holds_only_follow_ups_that_have_arrived_and_are_not_done(): void
    {
        $due = $this->meeting(['summary' => 'Due today', 'follow_up_on' => now()->toDateString()]);
        $overdue = $this->meeting(['summary' => 'Overdue', 'follow_up_on' => now()->subDays(2)->toDateString()]);
        $this->meeting(['summary' => 'Next week', 'follow_up_on' => now()->addWeek()->toDateString()]);
        $this->meeting(['summary' => 'No follow-up']);
        $done = $this->meeting(['summary' => 'Already done', 'follow_up_on' => now()->subDay()->toDateString()]);
        $done->update(['follow_up_done' => true]);

        $this->get(route('academic.care.meetings.index', ['follow_up' => 'due']))
            ->assertOk()
            ->assertViewHas('items', fn ($p) => $p->total() === 2 && $p->pluck('id')->sort()->values()->all() === collect([$due->id, $overdue->id])->sort()->values()->all())
            ->assertViewHas('dueCount', 2);

        $this->get(route('academic.care.meetings.index', ['follow_up' => 'upcoming']))->assertViewHas('items', fn ($p) => $p->total() === 1);
        $this->get(route('academic.care.meetings.index', ['follow_up' => 'done']))->assertViewHas('items', fn ($p) => $p->total() === 1);
    }

    public function test_a_follow_up_can_be_ticked_done_and_reopened_without_opening_the_form(): void
    {
        $m = $this->meeting(['follow_up_on' => now()->subDay()->toDateString()]);
        $url = route('academic.students.care.meetings.follow-up', [$this->student, $m]);

        $this->post($url)->assertSessionHas('status');
        $this->assertTrue($m->fresh()->follow_up_done);
        $this->get(route('academic.care.meetings.index', ['follow_up' => 'due']))->assertViewHas('items', fn ($p) => $p->total() === 0);

        $this->post($url);
        $this->assertFalse($m->fresh()->follow_up_done);

        // A meeting without a follow-up date has nothing to tick.
        $none = $this->meeting();
        $this->post(route('academic.students.care.meetings.follow-up', [$this->student, $none]))->assertNotFound();
    }

    public function test_the_daily_command_notifies_the_recorder_once_for_each_follow_up_that_arrived(): void
    {
        $m = $this->meeting(['summary' => 'PRIVATE DETAIL', 'follow_up_on' => now()->toDateString()]);
        $future = $this->meeting(['follow_up_on' => now()->addDays(5)->toDateString()]);
        $done = $this->meeting(['follow_up_on' => now()->subDay()->toDateString()]);
        $done->update(['follow_up_done' => true]);

        $this->artisan('care:remind-followups')->assertSuccessful();

        $this->assertCount(1, $this->recorder->notifications);
        $data = $this->recorder->notifications->first()->data;
        $this->assertStringContainsString('Follow Me', $data['body']);
        $this->assertStringNotContainsString('PRIVATE DETAIL', json_encode($data), 'a notification never carries the note');
        $this->assertSame(route('academic.students.care.meetings.show', [$this->student, $m]), $data['url']);
        $this->assertNotNull($m->fresh()->follow_up_notified_at);
        $this->assertNull($future->fresh()->follow_up_notified_at);
        $this->assertNull($done->fresh()->follow_up_notified_at);

        // Running again the same day announces nothing new.
        $this->artisan('care:remind-followups')->assertSuccessful();
        $this->assertCount(1, $this->recorder->fresh()->notifications);
    }

    public function test_a_new_follow_up_date_is_announced_again_and_a_dry_run_sends_nothing(): void
    {
        $m = $this->meeting(['follow_up_on' => now()->subDay()->toDateString()]);
        $this->artisan('care:remind-followups')->assertSuccessful();
        $this->assertCount(1, $this->recorder->fresh()->notifications);

        // Postponed to today: a new reminder is due.
        $this->put(route('academic.students.care.meetings.update', [$this->student, $m]), $this->carePayload('meetings', ['meeting_on' => now()->subDays(10)->toDateString(), 'follow_up_on' => now()->toDateString()]))->assertSessionHasNoErrors();
        $this->assertNull($m->fresh()->follow_up_notified_at);

        $this->artisan('care:remind-followups', ['--dry-run' => true])->assertSuccessful();
        $this->assertCount(1, $this->recorder->fresh()->notifications, 'dry run sends nothing');
        $this->assertNull($m->fresh()->follow_up_notified_at, 'dry run stamps nothing');

        $this->artisan('care:remind-followups')->assertSuccessful();
        $this->assertCount(2, $this->recorder->fresh()->notifications);
    }

    public function test_a_meeting_whose_recorder_has_no_active_login_is_skipped(): void
    {
        $m = $this->meeting(['follow_up_on' => now()->subDay()->toDateString()]);
        $this->recorder->forceFill(["is_active" => false])->save();

        $this->artisan('care:remind-followups')->assertSuccessful();

        $this->assertCount(0, $this->recorder->fresh()->notifications);
        $this->assertNull($m->fresh()->follow_up_notified_at);
    }

    public function test_the_command_is_registered_and_scheduled_daily(): void
    {
        $this->assertArrayHasKey('care:remind-followups', Artisan::all());

        $scheduled = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'care:remind-followups'));

        $this->assertNotNull($scheduled, 'scheduled in AcademicCoreServiceProvider');
        $this->assertSame('0 7 * * *', $scheduled->expression);
    }

    public function test_the_notification_class_has_the_shape_the_bell_expects(): void
    {
        $data = (new StudentFollowUpDue('Rima', '12 Dec 2026', 1, 2))->toArray($this->recorder);

        $this->assertSame(['icon', 'title', 'body', 'url'], array_keys($data));
    }
}
