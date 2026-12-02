<?php

namespace Modules\Fees\Tests\Feature;

use App\Models\User;
use App\Notifications\FeeDueReminder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Fees\Services\FeeReminderService;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\Foundation\Services\SettingService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Automatic fee reminders: only fees that are overdue / about to fall due count, nobody is nagged inside the
 * repeat window, and reach is recorded (and a student nobody can reach is counted, not silently dropped).
 */
class FeeReminderTest extends TestCase
{
    use DatabaseTransactions, FeesFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function svc(): FeeReminderService
    {
        return app(FeeReminderService::class);
    }

    private function family(string $name, string $mobile): Student
    {
        return app(StudentAdmissionService::class)->admit(
            ['first_name' => $name, 'guardian_name' => 'Parent '.$mobile, 'guardian_mobile' => $mobile] + $this->classAndSection()
        );
    }

    /** A fee of $amount due on $due (a Y-m-d date or null = no due date), assigned to the student. */
    private function fee(Student $s, float $amount, ?string $due): void
    {
        app(FeeService::class)->assignToStudent($this->master($amount, ['due_date' => $due]), $s->id);
    }

    private function days(int $n): string
    {
        return now()->addDays($n)->toDateString();
    }

    // ---- who counts ----------------------------------------------------------------------------

    public function test_only_overdue_soon_due_and_undated_fees_count_and_a_far_future_fee_does_not(): void
    {
        $s = $this->family('Mixed', '01800000001');
        $this->fee($s, 100, $this->days(-5));    // overdue
        $this->fee($s, 200, $this->days(2));     // due within the 3-day window
        $this->fee($s, 400, null);               // no due date: owed from the day it was assigned
        $this->fee($s, 800, $this->days(30));    // not for a month yet: must not be in the figure

        $c = $this->svc()->candidates()->firstWhere(fn ($x) => $x['student']->id === $s->id);

        $this->assertSame(700.0, $c['due'], 'the reminder quotes only what is due or nearly due');
        $this->assertSame(3, $c['count']);
        $this->assertTrue($c['overdue']);
        $this->assertSame($this->days(-5), $c['earliest']->toDateString());
    }

    public function test_a_family_whose_only_fee_is_far_in_the_future_is_not_a_candidate(): void
    {
        $s = $this->family('Early', '01800000002');
        $this->fee($s, 500, $this->days(30));

        $this->assertNull($this->svc()->candidates()->firstWhere(fn ($x) => $x['student']->id === $s->id));
    }

    public function test_the_before_window_is_the_schools_setting(): void
    {
        $s = $this->family('Window', '01800000003');
        $this->fee($s, 500, $this->days(10));

        $this->assertNull($this->svc()->candidates()->firstWhere(fn ($x) => $x['student']->id === $s->id), 'default 3 days: not yet');

        $this->svc()->save(true, 14, 7, 1);
        $this->assertNotNull($this->svc()->candidates()->firstWhere(fn ($x) => $x['student']->id === $s->id), '14 days ahead: now it counts');
    }

    public function test_paid_fees_and_rounding_dust_are_ignored(): void
    {
        $paid = $this->family('Paid', '01800000004');
        $this->pay($this->assignment(300, $paid), 300);

        $dust = $this->family('Dust', '01800000005');
        $a = app(FeeService::class)->assignToStudent($this->master(100, ['due_date' => $this->days(-1)]), $dust->id);
        $this->pay($a, 99.5);                                   // owes 0.50, under the 1 minimum

        $ids = $this->svc()->candidates()->pluck('student.id')->all();
        $this->assertNotContains($paid->id, $ids);
        $this->assertNotContains($dust->id, $ids);
    }

    public function test_overdue_comes_before_merely_soon_due_and_bigger_before_smaller(): void
    {
        $soon = $this->family('Soon', '01800000006');
        $this->fee($soon, 9000, $this->days(1));
        $late = $this->family('Late', '01800000007');
        $this->fee($late, 100, $this->days(-9));

        $order = $this->svc()->candidates()->pluck('student.id')->all();

        $this->assertLessThan(array_search($soon->id, $order), array_search($late->id, $order), 'an overdue fee outranks a bigger one that is only coming due');
    }

    // ---- sending, repeat rule, reach -----------------------------------------------------------

    public function test_a_run_reminds_the_student_and_guardian_logs_it_and_records_reach(): void
    {
        Notification::fake();
        $s = $this->family('Reminded', '01800000008');
        $this->fee($s, 750, $this->days(-2));
        $s->guardian->user->updatePushSubscription('https://push.example.test/fee', 'k', 't');

        $r = $this->svc()->run();

        $this->assertSame(1, $r['sent']);
        Notification::assertSentTo($s->user, FeeDueReminder::class);
        Notification::assertSentTo($s->guardian->user, FeeDueReminder::class);

        $log = DB::table('fee_reminder_logs')->where('student_id', $s->id)->first();
        $this->assertSame('750.00', $log->amount);
        $this->assertSame(1, (int) $log->overdue);
        $this->assertSame(2, (int) $log->recipients);
        $this->assertSame(1, (int) $log->push_ready, 'only the guardian has a device to push to');
    }

    public function test_the_same_family_is_not_reminded_again_inside_the_repeat_window(): void
    {
        Notification::fake();
        $s = $this->family('Nagged', '01800000009');
        $this->fee($s, 500, $this->days(-1));

        $this->assertSame(1, $this->svc()->run()['sent']);

        $again = $this->svc()->run();
        $this->assertSame(0, $again['sent']);
        $this->assertSame(1, $again['recent'], 'counted as skipped-recently, not silently lost');

        // A week and a day later the window has passed.
        DB::table('fee_reminder_logs')->where('student_id', $s->id)->update(['sent_at' => now()->subDays(8)]);
        $this->assertSame(1, $this->svc()->run()['sent']);

        // A deliberate re-send ignores the window.
        $this->assertSame(1, $this->svc()->run(false, true)['sent']);
    }

    public function test_a_student_nobody_can_reach_is_counted_and_not_logged(): void
    {
        Notification::fake();
        $s = $this->family('Unreachable', '01800000010');
        $this->fee($s, 500, $this->days(-1));
        User::whereKey([$s->user_id, $s->guardian->user_id])->update(['is_active' => false]);

        $r = $this->svc()->run();

        $this->assertSame(0, $r['sent']);
        $this->assertSame(1, $r['no_account']);
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('fee_reminder_logs')->count());
    }

    public function test_a_dry_run_sends_and_logs_nothing(): void
    {
        Notification::fake();
        $s = $this->family('Dry', '01800000011');
        $this->fee($s, 500, $this->days(-1));

        $r = $this->svc()->run(true);

        $this->assertSame(1, $r['sent'], 'reports who WOULD be reminded');
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('fee_reminder_logs')->count());
    }

    public function test_the_notification_says_overdue_when_it_is_and_carries_the_figure(): void
    {
        $u = User::create(['name' => 'P', 'username' => 'p-x', 'password' => bcrypt('x'), 'is_active' => true]);

        $late = (new FeeDueReminder('Rafi', 1500, 2, true))->toArray($u);
        $soon = (new FeeDueReminder('Rafi', 1500, 2, false))->toArray($u);

        $this->assertSame(__('fr.notif_overdue_title'), $late['title']);
        $this->assertStringContainsString('1,500', $late['body']);
        $this->assertStringContainsString('Rafi', $late['body']);
        $this->assertSame(__('ui.notif_fee_due'), $soon['title']);
        $this->assertNotSame($late['title'], $soon['title']);
    }

    // ---- the command and the schedule ----------------------------------------------------------

    public function test_the_command_respects_the_switch_and_force_overrides_it(): void
    {
        Notification::fake();
        $s = $this->family('Switched', '01800000012');
        $this->fee($s, 500, $this->days(-1));
        $this->svc()->save(false, 3, 7, 1);

        $this->artisan('fees:remind-due')->expectsOutputToContain('switched off')->assertSuccessful();
        Notification::assertNothingSent();

        $this->artisan('fees:remind-due', ['--force' => true])->expectsOutputToContain('Reminded 1 student')->assertSuccessful();
        Notification::assertSentTo($s->user, FeeDueReminder::class);
    }

    public function test_the_command_dry_run_lists_who_would_be_reminded(): void
    {
        $s = $this->family('Listed', '01800000013');
        $this->fee($s, 640, $this->days(-4));

        $this->assertSame(0, Artisan::call('fees:remind-due', ['--dry-run' => true]));
        $out = Artisan::output();

        $this->assertMatchesRegularExpression('/would notify Listed\s+due\s+640\.00\s+\(1 fee, overdue, 2 recipients\)/', $out);
        $this->assertStringContainsString('Dry run: would remind 1 student(s)', $out);
        $this->assertSame(0, DB::table('fee_reminder_logs')->count());
    }

    public function test_it_is_scheduled_every_morning_not_once_a_month(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'fees:remind-due'));

        $this->assertNotNull($event, 'the command is scheduled');
        $this->assertSame('0 9 * * *', $event->expression);
    }

    // ---- the screen ----------------------------------------------------------------------------

    public function test_the_screen_shows_the_rules_and_who_is_due_a_reminder(): void
    {
        $s = $this->family('Screened', '01800000014');
        $this->fee($s, 990, $this->days(-3));

        $this->get(route('fees.reminders.edit'))
            ->assertOk()
            ->assertSee('Screened')->assertSee('990.00')
            ->assertSee(__('fr.will_send'))
            ->assertSee(__('fr.send_now'));
    }

    public function test_the_rules_save_and_are_validated(): void
    {
        $this->put(route('fees.reminders.update'), ['before_days' => 5, 'repeat_days' => 10, 'min_amount' => 25])
            ->assertRedirect(route('fees.reminders.edit'));

        $this->assertFalse($this->svc()->enabled(), 'an unticked box saves as off');
        $this->assertSame(5, $this->svc()->beforeDays());
        $this->assertSame(10, $this->svc()->repeatDays());
        $this->assertSame(25.0, $this->svc()->minAmount());

        $this->put(route('fees.reminders.update'), ['enabled' => 1, 'before_days' => 999, 'repeat_days' => 0, 'min_amount' => 0])
            ->assertSessionHasErrors(['before_days', 'repeat_days', 'min_amount']);
    }

    public function test_send_now_reminds_and_reports_the_counts(): void
    {
        Notification::fake();
        $s = $this->family('Pressed', '01800000015');
        $this->fee($s, 500, $this->days(-1));

        $this->post(route('fees.reminders.send'))
            ->assertRedirect(route('fees.reminders.edit'))
            ->assertSessionHas('status', __('fr.reminded_n', ['n' => 1, 'recent' => 0, 'none' => 0]));

        // Pressing it again is harmless: the repeat rule skips them.
        $this->post(route('fees.reminders.send'))->assertSessionHas('status', __('fr.reminded_n', ['n' => 0, 'recent' => 1, 'none' => 0]));
    }

    public function test_it_needs_the_fee_structure_permission(): void
    {
        Role::findOrCreate('nobody', 'web');
        $u = User::create(['name' => 'N', 'username' => 'nobody', 'password' => bcrypt('x'), 'is_active' => true]);
        $u->assignRole('nobody');
        $this->actingAs($u);

        $this->get(route('fees.reminders.edit'))->assertForbidden();
        $this->put(route('fees.reminders.update'), ['before_days' => 1, 'repeat_days' => 1, 'min_amount' => 1])->assertForbidden();
        $this->post(route('fees.reminders.send'))->assertForbidden();
    }

    public function test_the_menu_offers_the_reminders_and_carry_forward_pages(): void
    {
        $urls = collect($this->getJson(route('search.pages'))->json())->pluck('url');

        $this->assertTrue($urls->contains(route('fees.reminders.edit')));
        $this->assertTrue($urls->contains(route('fees.carry.index')));
    }

    protected function tearDown(): void
    {
        app(SettingService::class)->flush();
        parent::tearDown();
    }
}
