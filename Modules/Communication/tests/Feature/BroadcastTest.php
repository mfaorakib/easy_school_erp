<?php

namespace Modules\Communication\Tests\Feature;

use App\Models\User;
use App\Notifications\SchoolMessage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Communication\Models\Broadcast;
use Modules\Communication\Models\MessageTemplate;
use Modules\Communication\Services\BroadcastService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\HumanResource\Models\Staff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "Send message": who a message is for, what each person reads, how honestly its reach is reported, and the log.
 */
class BroadcastTest extends TestCase
{
    use DatabaseTransactions, FeesFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function svc(): BroadcastService
    {
        return app(BroadcastService::class);
    }

    /** A child with their own login and a guardian with one (guardian_mobile identifies the family). */
    private function child(string $name, string $guardianMobile, array $over = []): Student
    {
        return app(StudentAdmissionService::class)->admit(
            ['first_name' => $name, 'guardian_name' => 'Parent '.$guardianMobile, 'guardian_mobile' => $guardianMobile] + $over + $this->classAndSection()
        );
    }

    private function names(array $plan): array
    {
        return $plan['deliveries']->map(fn ($d) => $d['user']->name.': '.$d['body'])->sort()->values()->all();
    }

    // ---- audiences -----------------------------------------------------------------------------

    public function test_a_message_to_everyone_reaches_each_child_and_their_guardian_with_their_own_words(): void
    {
        $this->child('Aliya', '01700000001');
        $plan = $this->svc()->plan('guardians', [], 'Hello', 'Hi {name}, about {student}');

        $this->assertSame(1, $plan['targets']);
        $this->assertSame(['Aliya: Hi Aliya, about Aliya', 'Parent 01700000001: Hi Parent 01700000001, about Aliya'], $this->names($plan));
    }

    public function test_a_guardian_of_two_children_gets_one_message_each_when_it_names_the_child_and_one_when_it_does_not(): void
    {
        $this->child('Karim', '01700000002');
        $this->child('Rahim', '01700000002');   // same phone = same family = same guardian login

        $named = $this->svc()->plan('guardians', [], 'Notice', '{student} has a test');
        $parent = $named['deliveries']->filter(fn ($d) => str_starts_with($d['user']->name, 'Parent'));
        $this->assertCount(2, $parent, 'two different messages: one per child');

        $plain = $this->svc()->plan('guardians', [], 'Notice', 'School is closed tomorrow');
        $parent = $plain['deliveries']->filter(fn ($d) => str_starts_with($d['user']->name, 'Parent'));
        $this->assertCount(1, $parent, 'the same words are never sent to the same login twice');
    }

    public function test_a_class_audience_reaches_only_that_class_and_section(): void
    {
        $mine = $this->child('Insider', '01700000003');
        $other = SchoolClass::create(['name' => 'Class Z', 'is_active' => true]);
        $this->child('Outsider', '01700000004', ['class_id' => $other->id]);

        $plan = $this->svc()->plan('class', ['class_id' => $this->classAndSection()['class_id']], 'T', '{student}');

        $this->assertSame(1, $plan['targets']);
        $this->assertContains('Parent 01700000003: Insider', $this->names($plan));
        $this->assertNotContains('Parent 01700000004: Outsider', $this->names($plan));
    }

    public function test_the_fees_due_audience_fills_each_childs_own_amount_and_honours_the_minimum(): void
    {
        $owes = $this->child('Debtor', '01700000005');
        $this->pay($this->assignment(1000, $owes), 250);                 // owes 750
        $small = $this->child('Almost', '01700000006');
        $this->pay($this->assignment(500, $small), 495);                 // owes 5
        $paid = $this->child('Settled', '01700000007');
        $this->pay($this->assignment(300, $paid), 300);                  // owes nothing

        $all = $this->svc()->plan('fee_due', ['min_due' => 1], 'Fee', '{student} owes ৳{due}');
        $this->assertSame(2, $all['targets'], 'the settled child is not messaged');
        $this->assertContains('Parent 01700000005: Debtor owes ৳750', $this->names($all));
        $this->assertContains('Parent 01700000006: Almost owes ৳5', $this->names($all));

        $big = $this->svc()->plan('fee_due', ['min_due' => 100], 'Fee', '{student} owes ৳{due}');
        $this->assertSame(1, $big['targets']);
        $this->assertSame(['Debtor', 'Parent 01700000005'], $big['deliveries']->pluck('user.name')->sort()->values()->all());
    }

    public function test_the_absent_audience_reaches_those_marked_absent_on_that_day_only(): void
    {
        $gone = $this->child('Gone', '01700000008');
        $here = $this->child('Here', '01700000009');
        foreach ([[$gone, 'A'], [$here, 'P']] as [$s, $status]) {
            StudentAttendance::create($this->classAndSection() + [
                'student_id' => $s->id, 'date' => now()->toDateString(), 'status' => $status,
                'academic_year_id' => \App\Core\Support\Context::academicYearId(),
            ]);
        }

        $plan = $this->svc()->plan('absent', ['date' => now()->toDateString()], 'Absent', '{student} was absent on {date}');

        $this->assertSame(1, $plan['targets']);
        $this->assertContains('Parent 01700000008: Gone was absent on '.now()->format('d M Y'), $this->names($plan));
    }

    public function test_the_staff_audience_reaches_active_staff_logins(): void
    {
        $user = User::create(['name' => 'Teacher One', 'username' => 'teacher-one', 'password' => bcrypt('x'), 'is_active' => true]);
        Staff::create(['user_id' => $user->id, 'staff_no' => 'S-1', 'full_name' => 'Teacher One', 'first_name' => 'Teacher', 'is_active' => true]);
        $gone = User::create(['name' => 'Left', 'username' => 'left', 'password' => bcrypt('x'), 'is_active' => true]);
        Staff::create(['user_id' => $gone->id, 'staff_no' => 'S-2', 'full_name' => 'Left', 'first_name' => 'Left', 'is_active' => false]);

        $plan = $this->svc()->plan('staff', [], 'Meeting', 'Hello {name}');

        $this->assertSame(['Teacher One: Hello Teacher One'], $this->names($plan));
    }

    // ---- honest reach --------------------------------------------------------------------------

    public function test_the_preview_says_how_many_have_a_login_how_many_have_push_and_how_many_cannot_be_reached(): void
    {
        $a = $this->child('Reached', '01700000010');
        $b = $this->child('Nobody', '01700000011');
        // Nobody: neither the child's nor the guardian's login is usable.
        User::whereKey([$b->user_id, $b->guardian->user_id])->update(['is_active' => false]);
        // Reached's guardian has the app installed with notifications on.
        $a->guardian->user->updatePushSubscription('https://push.example.test/endpoint', 'p256dh-key', 'auth-token');

        $p = $this->svc()->preview('guardians', [], 'T', 'B');

        $this->assertSame(2, $p['targets']);
        $this->assertSame(2, $p['recipients'], 'Reached\'s own login and their guardian\'s');
        $this->assertSame(1, $p['push'], 'only the guardian turned notifications on');
        $this->assertSame(1, $p['no_account']);
        $this->assertNotNull($p['sample']);
    }

    // ---- sending -------------------------------------------------------------------------------

    public function test_sending_logs_what_each_person_got_and_notifies_them(): void
    {
        Notification::fake();
        $s = $this->child('Sent', '01700000012');
        $s->guardian->user->updatePushSubscription('https://push.example.test/e2', 'k', 't');

        $b = $this->svc()->send('guardians', [], 'Hello', 'About {student}', $this->actingUserId());

        $this->assertSame(2, $b->recipient_count);
        $this->assertSame(1, $b->push_count);
        $this->assertSame(2, $b->recipients()->count());
        $row = $b->recipients()->where('user_id', $s->guardian->user_id)->firstOrFail();
        $this->assertSame('About Sent', $row->body);
        $this->assertTrue($row->has_push);
        $this->assertFalse($b->recipients()->where('user_id', $s->user_id)->firstOrFail()->has_push);

        Notification::assertSentTo($s->guardian->user, SchoolMessage::class, fn (SchoolMessage $n) => $n->toArray($s->guardian->user)['body'] === 'About Sent');
        Notification::assertSentTo($s->user, SchoolMessage::class);
    }

    public function test_it_lands_in_the_bell_for_someone_with_no_phone_notifications(): void
    {
        $s = $this->child('Bell', '01700000013');

        $this->svc()->send('guardians', [], 'Closed', 'School is closed', null);

        $n = $s->guardian->user->notifications()->firstOrFail();
        $this->assertSame('Closed', $n->data['title']);
        $this->assertSame('School is closed', $n->data['body']);
        $this->assertStringEndsWith('/portal', $n->data['url'], 'a guardian lands in their own portal');
    }

    // ---- the screens ---------------------------------------------------------------------------

    public function test_a_placeholder_the_audience_cannot_fill_is_refused_not_sent_as_literal_text(): void
    {
        Notification::fake();
        $this->child('Plain', '01700000014');

        $this->post(route('communication.broadcasts.store'), ['audience' => 'guardians', 'title' => 'Fee', 'body' => 'You owe ৳{due}'])
            ->assertSessionHasErrors('body');

        Notification::assertNothingSent();
        $this->assertSame(0, Broadcast::count());
    }

    public function test_the_class_is_required_for_a_class_audience(): void
    {
        $this->post(route('communication.broadcasts.preview'), ['audience' => 'class', 'title' => 'T', 'body' => 'B'])
            ->assertSessionHasErrors('class_id');
    }

    public function test_preview_shows_the_numbers_without_sending_and_store_sends_and_redirects_to_the_log(): void
    {
        Notification::fake();
        $this->child('Shown', '01700000015');
        $payload = ['audience' => 'guardians', 'title' => 'Hi', 'body' => 'Hello {student}'];

        $this->post(route('communication.broadcasts.preview'), $payload)
            ->assertOk()->assertSee('Hello Shown')->assertSee(__('bc.stat_recipients'));
        Notification::assertNothingSent();
        $this->assertSame(0, Broadcast::count(), 'a preview sends nothing and logs nothing');

        $resp = $this->post(route('communication.broadcasts.store'), $payload);
        $b = Broadcast::firstOrFail();
        $resp->assertRedirect(route('communication.broadcasts.show', $b))->assertSessionHas('status', __('bc.sent_to', ['n' => 2]));
        $this->assertSame(auth()->id(), $b->sent_by);
    }

    public function test_the_log_lists_sends_and_shows_exactly_what_each_person_got(): void
    {
        $this->child('Logged', '01700000016');
        $b = $this->svc()->send('guardians', [], 'Sports day', 'Come and see {student}', null);

        $this->get(route('communication.broadcasts.index'))->assertOk()->assertSee('Sports day');
        $this->get(route('communication.broadcasts.show', $b))->assertOk()->assertSee('Come and see Logged')->assertSee('Parent 01700000016');
    }

    public function test_it_needs_the_notice_permission(): void
    {
        Role::findOrCreate('nobody', 'web');
        $u = User::create(['name' => 'N', 'username' => 'nobody', 'password' => bcrypt('x'), 'is_active' => true]);
        $u->assignRole('nobody');
        $this->actingAs($u);

        $this->get(route('communication.broadcasts.create'))->assertForbidden();
        $this->post(route('communication.broadcasts.store'), ['audience' => 'staff', 'title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->get(route('communication.broadcasts.index'))->assertForbidden();
        $this->get(route('communication.templates.index'))->assertForbidden();
    }

    // ---- templates -----------------------------------------------------------------------------

    public function test_templates_follow_the_trash_lifecycle_and_prefill_the_compose_screen(): void
    {
        $this->post(route('communication.templates.store'), [
            'name' => 'Fee note', 'category' => 'fee', 'title' => 'Fee due', 'body' => '{student} owes ৳{due}', 'is_active' => 1,
        ])->assertRedirect(route('communication.templates.index'));
        $t = MessageTemplate::firstOrFail();

        $this->get(route('communication.broadcasts.create', ['template' => $t->id]))->assertOk()->assertSee('{student} owes', false);

        $this->delete(route('communication.templates.destroy', $t));
        $this->assertSoftDeleted($t);
        $this->get(route('communication.templates.index', ['trashed' => 1]))->assertOk()->assertSee('Fee note');
        $this->get(route('communication.broadcasts.create', ['template' => $t->id]))->assertOk()->assertDontSee('{student} owes', false);

        $this->post(route('communication.templates.restore', $t->id))->assertRedirect();
        $this->assertNull($t->fresh()->deleted_at);

        $this->delete(route('communication.templates.destroy', $t));
        $this->delete(route('communication.templates.force', $t->id));
        $this->assertDatabaseMissing('message_templates', ['id' => $t->id]);
    }

    public function test_sample_templates_are_added_on_request_and_never_duplicated(): void
    {
        $this->post(route('communication.templates.samples'))->assertRedirect(route('communication.templates.index'));
        $this->assertSame(4, MessageTemplate::count());

        $this->post(route('communication.templates.samples'));
        $this->assertSame(4, MessageTemplate::count(), 'pressing it again adds nothing');
        $this->assertTrue(MessageTemplate::where('body', 'like', '%{due}%')->exists());
    }

    public function test_a_template_validates_its_fields(): void
    {
        $this->post(route('communication.templates.store'), ['name' => '', 'category' => 'nope', 'title' => '', 'body' => str_repeat('x', 501)])
            ->assertSessionHasErrors(['name', 'category', 'title', 'body']);
    }

    public function test_the_menu_offers_the_new_pages(): void
    {
        $urls = collect($this->getJson(route('search.pages'))->json())->pluck('url');

        $this->assertTrue($urls->contains(route('communication.broadcasts.create')));
        $this->assertTrue($urls->contains(route('communication.broadcasts.index')));
        $this->assertTrue($urls->contains(route('communication.templates.index')));
    }

    private function actingUserId(): int
    {
        return (int) auth()->id();
    }
}
