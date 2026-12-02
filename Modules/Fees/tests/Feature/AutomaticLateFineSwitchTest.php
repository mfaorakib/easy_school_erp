<?php

namespace Modules\Fees\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Models\ActivityLog;
use Modules\AcademicCore\Services\StudentProfile\FeesTab;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeRules;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\Foundation\Models\Setting;
use Modules\Printing\Services\SheetService;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * "Automatic late fines": a reversible, school-wide switch (Fees -> Fee rules), OFF by default.
 *
 * OFF: nobody is fined automatically - the balance, the collect screen, the student ledger and the profile show
 * no late fine, and the late-fine fields leave the fee form. What is stored on the fees and every fine already
 * collected stay exactly as they were. ON: the old behaviour, unchanged. A fine on a SPECIFIC student
 * (StudentFine) is a different thing and is not touched by the switch.
 */
class AutomaticLateFineSwitchTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    private FeeService $fees;

    private FeeRules $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->fees = app(FeeService::class);
        $this->rules = app(FeeRules::class);
    }

    /** A 1,000 fee, 10 days overdue, with a 5% automatic late fine saved on it (50). */
    private function overdue(): FeeAssignment
    {
        $master = $this->master(1000, [
            'due_date' => now()->subDays(10)->toDateString(),
            'fine_type' => 'percentage', 'fine_value' => 5,
        ]);

        return $this->fees->assignToStudent($master, $this->student('Late Payer')->id);
    }

    public function test_the_switch_is_off_until_a_school_turns_it_on(): void
    {
        $this->assertFalse($this->rules->autoLateFine());
        $this->assertNull(Setting::where('key', FeeRules::AUTO_LATE_FINE)->first(), 'nothing is stored until somebody saves the screen');
    }

    // ---------------------------------------------------------------- OFF

    public function test_off_the_balance_the_ledger_and_the_fee_have_no_late_fine(): void
    {
        $a = $this->overdue();

        $this->assertSame(0.0, $a->master->fineFor(now()));
        $this->assertSame(0.0, $this->fees->balance($a)['fineDue']);
        $this->assertSame(1000.0, $this->fees->balance($a)['due'], 'the fee itself is still owed in full');
        $this->assertSame(0.0, $this->fees->studentLedger($a->student_id)[0]['balance']['fineDue']);
        $this->assertSame(0.0, $this->fees->ledgersFor([$a->student_id])[$a->student_id][0]['balance']['fineDue']);
    }

    public function test_off_the_collect_screen_shows_and_prefills_no_late_fine(): void
    {
        $a = $this->overdue();

        $html = $this->get('/fees/collect?student_id='.$a->student_id)->assertOk()->getContent();

        $this->assertStringNotContainsString('name="fine"', $html, 'no fine box to pre-fill');
        $this->assertStringContainsString('name="amount"', $html, 'the screen itself still collects the fee');
    }

    public function test_off_collecting_without_a_fine_records_a_payment_with_no_fine(): void
    {
        $a = $this->overdue();

        $this->post('/fees/collect', [
            'fee_assignment_id' => $a->id, 'amount' => 400, 'method' => 'Cash', 'paid_on' => date('Y-m-d'),
        ])->assertSessionHasNoErrors();

        $payment = $a->payments()->first();
        $this->assertSame(0.0, (float) $payment->fine);
        $this->assertSame(600.0, $this->fees->balance($a->fresh())['due']);
    }

    public function test_off_the_student_profile_has_no_late_fine_figure(): void
    {
        $a = $this->overdue();

        $rows = FeesTab::ledger($a->student_id);
        $this->assertSame(0.0, $rows->first()['balance']['fineDue']);
        $this->assertSame(0.0, FeesTab::totals($rows)['late']);

        $student = $a->student;
        $url = route('academic.students.show', ['student' => $student->id, 'tab' => 'fees', 'year' => 'all']);
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('<th class="col-num">'.__('p5.late_fine').'</th>', $html, 'the late-fine column is gone while the switch is off');
        $this->assertStringContainsString(__('p5.fee_ledger'), $html, 'the ledger itself is still there');

        $this->rules->setAutoLateFine(true);
        $on = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('<th class="col-num">'.__('p5.late_fine').'</th>', $on);
        $this->assertStringContainsString(__('p5.late_fines'), $on, 'and the 50 late fine counts towards what is outstanding again');
    }

    public function test_due_notices_only_ever_show_what_the_fee_still_owes(): void
    {
        $a = $this->overdue();
        $sheets = app(SheetService::class);

        $off = $sheets->dueNotices([$a->student_id], null, null);
        $this->rules->setAutoLateFine(true);
        $on = $sheets->dueNotices([$a->student_id], null, null);

        $this->assertCount(1, $off['notices']);
        $this->assertEquals(1000.0, $off['notices'][0]['total_due']);
        $this->assertEquals($off['notices'][0]['total_due'], $on['notices'][0]['total_due'], 'a due notice reads the fee due, never a late fine, so the switch cannot change it');
    }

    public function test_off_the_fee_form_hides_the_late_fine_fields_and_keeps_what_is_saved(): void
    {
        $master = $this->master(1000, ['due_date' => now()->subDays(10)->toDateString(), 'fine_type' => 'percentage', 'fine_value' => 5]);

        $edit = $this->get("/fees/masters/{$master->id}/edit")->assertOk()->getContent();
        $this->assertStringNotContainsString('name="fine_type"', $edit);
        $this->assertStringNotContainsString('name="fine_value"', $edit);
        $this->assertStringContainsString(route('fees.rules.edit'), $edit, 'a pointer to where it is turned on');

        // Saving the form without the fields must not wipe the stored late fine.
        $this->put("/fees/masters/{$master->id}", [
            'fee_group_id' => $master->fee_group_id, 'fee_type_id' => $master->fee_type_id, 'amount' => 1200,
            'due_date' => now()->subDays(10)->toDateString(),
        ])->assertSessionHasNoErrors();

        $fresh = $master->fresh();
        $this->assertSame(1200.0, (float) $fresh->amount);
        $this->assertSame('percentage', $fresh->fine_type);
        $this->assertSame(5.0, (float) $fresh->fine_value);

        // A fee created while it is off starts with no late fine; and fine fields posted anyway are ignored.
        $group = FeeGroup::create(['name' => 'Exam', 'is_active' => true]);
        $type = FeeType::create(['name' => 'Exam fee', 'is_active' => true]);
        $this->post('/fees/masters', ['fee_group_id' => $group->id, 'fee_type_id' => $type->id, 'amount' => 300, 'fine_type' => 'fixed', 'fine_value' => 99])
            ->assertSessionHasNoErrors();
        $created = FeeMaster::where('fee_type_id', $type->id)->first();
        $this->assertSame('none', $created->fresh()->fine_type);
        $this->assertSame(0.0, (float) $created->fresh()->fine_value);
    }

    public function test_off_the_fee_list_and_view_do_not_show_a_late_fine(): void
    {
        $master = $this->master(1000, ['fine_type' => 'fixed', 'fine_value' => 37]);

        $this->get('/fees/masters')->assertOk()->assertDontSee('37.00');
        $this->get("/fees/masters/{$master->id}")->assertOk()->assertDontSee('37.00');

        $this->rules->setAutoLateFine(true);
        $this->get('/fees/masters')->assertOk()->assertSee('37.00');
        $this->get("/fees/masters/{$master->id}")->assertOk()->assertSee('37.00');
    }

    // ---------------------------------------------------------------- ON

    public function test_on_it_is_exactly_the_old_behaviour(): void
    {
        $a = $this->overdue();
        $this->rules->setAutoLateFine(true);

        $this->assertTrue($this->rules->autoLateFine());
        $this->assertSame(50.0, $a->master->fresh()->fineFor(now()));
        $this->assertSame(50.0, $this->fees->balance($a)['fineDue']);
        $this->assertSame(50.0, $this->fees->studentLedger($a->student_id)[0]['balance']['fineDue']);

        $html = $this->get('/fees/collect?student_id='.$a->student_id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="fine"[^>]*value="50(\.00)?"/', $html, 'the collect screen pre-fills the late fine again');

        $this->assertSame(50.0, FeesTab::totals(FeesTab::ledger($a->student_id))['late']);
    }

    public function test_on_the_fee_form_offers_the_late_fine_fields_and_validates_them(): void
    {
        $this->rules->setAutoLateFine(true);
        $master = $this->master(1000, ['fine_type' => 'fixed', 'fine_value' => 30]);

        $html = $this->get("/fees/masters/{$master->id}/edit")->assertOk()->getContent();
        $this->assertStringContainsString('name="fine_type"', $html);
        $this->assertStringContainsString('name="fine_value"', $html);

        $this->put("/fees/masters/{$master->id}", [
            'fee_group_id' => $master->fee_group_id, 'fee_type_id' => $master->fee_type_id, 'amount' => 1000, 'fine_type' => 'percentage', 'fine_value' => 500,
        ])->assertSessionHasErrors('fine_value');
        $this->put("/fees/masters/{$master->id}", [
            'fee_group_id' => $master->fee_group_id, 'fee_type_id' => $master->fee_type_id, 'amount' => 1000, 'fine_type' => 'fixed',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $master->fresh()->fine_value, 'a missing value becomes 0, as before');
    }

    // ---------------------------------------------------------------- reversible, nothing deleted

    public function test_flipping_the_switch_back_and_forth_changes_nothing_that_is_stored(): void
    {
        $a = $this->overdue();
        $this->rules->setAutoLateFine(true);

        // a fine collected while it was on...
        $this->fees->collect($a, ['amount' => 400, 'fine' => 50, 'method' => 'Cash']);
        $manual = $this->fine($a->student, 75);   // ...and a fine imposed on this specific student

        $this->rules->setAutoLateFine(false);

        $this->assertSame(50.0, (float) $a->payments()->first()->fine, 'the fine already collected stays on the payment');
        $this->assertSame('percentage', $a->master->fresh()->fine_type);
        $this->assertSame(5.0, (float) $a->master->fresh()->fine_value);
        $this->assertSame(0.0, $this->fees->balance($a->fresh())['fineDue']);
        $this->assertSame(600.0, $this->fees->balance($a->fresh())['due']);
        $this->assertNotNull($manual->fresh(), 'a fine imposed on a specific student is not touched by the switch');
        $this->assertSame('pending', $manual->fresh()->status());

        $this->rules->setAutoLateFine(true);
        // 50 was collected, so nothing more is owed as a late fine - same as before the flip.
        $this->assertSame(0.0, $this->fees->balance($a->fresh())['fineDue']);
        $this->assertSame(50.0, $a->master->fresh()->fineFor(now()));
    }

    // ---------------------------------------------------------------- the Fee rules screen

    public function test_the_rules_screen_saves_the_switch_and_is_linked_from_the_sidebar(): void
    {
        $this->master(1000, ['fine_type' => 'fixed', 'fine_value' => 30]);

        $page = $this->get(route('fees.rules.edit'))->assertOk();
        $page->assertSee(__('p12.auto_late_fine'))->assertSee(__('p12.auto_late_fine_state_off'));
        $this->assertStringContainsString(__('p12.stored_fines_note', ['n' => 1]), $page->getContent());
        $this->assertStringContainsString('href="'.route('fees.rules.edit').'"', $this->get(route('fees.collect.index'))->getContent(), 'sidebar link');

        $this->put(route('fees.rules.update'), ['auto_late_fine' => 1])->assertRedirect(route('fees.rules.edit'))->assertSessionHas('status');
        $this->assertTrue(app(FeeRules::class)->autoLateFine());
        $this->get(route('fees.rules.edit'))->assertSee(__('p12.auto_late_fine_state_on'));
        $this->assertNotNull(ActivityLog::where('action', 'setting.created')->latest('id')->first(), 'the change is in the activity log');

        $this->put(route('fees.rules.update'), ['auto_late_fine' => 0])->assertSessionHas('status');
        $this->assertFalse(app(FeeRules::class)->autoLateFine());
        $this->assertSame('bool', Setting::where('key', FeeRules::AUTO_LATE_FINE)->value('type'));
        $this->assertSame('fees', Setting::where('key', FeeRules::AUTO_LATE_FINE)->value('group'));

        $this->put(route('fees.rules.update'), [])->assertSessionHasErrors('auto_late_fine');
        $this->put(route('fees.rules.update'), ['auto_late_fine' => 'maybe'])->assertSessionHasErrors('auto_late_fine');
    }

    public function test_the_rules_screen_needs_fees_masters_edit(): void
    {
        $viewer = User::create(['name' => 'Viewer', 'username' => 'viewer', 'password' => bcrypt('x'), 'is_active' => true]);
        $viewer->givePermissionTo(['fees.view', 'fees.masters.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer);

        $this->get(route('fees.rules.edit'))->assertForbidden();
        $this->put(route('fees.rules.update'), ['auto_late_fine' => 1])->assertForbidden();
        $this->assertFalse($this->rules->autoLateFine());

        $editor = User::create(['name' => 'Editor', 'username' => 'editor', 'password' => bcrypt('x'), 'is_active' => true]);
        $editor->givePermissionTo(['fees.view', 'fees.masters.edit']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($editor)->get(route('fees.rules.edit'))->assertOk();
    }
}
