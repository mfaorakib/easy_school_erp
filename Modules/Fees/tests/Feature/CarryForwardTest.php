<?php

namespace Modules\Fees\Tests\Feature;

use App\Core\Support\Context;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * Carry forward: what a student still owes when a year closes becomes a real fee in the new year.
 *
 * Before this, FeeService::carryForwardUnpaid() existed but nothing called it and what it wrote was a
 * note nothing could pay or count: once the year changed, last year's dues simply fell out of every
 * ledger, due list and reminder.
 */
class CarryForwardTest extends TestCase
{
    use DatabaseTransactions, FeesFixtures;

    private AcademicYear $old;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->old = AcademicYear::query()->where('is_active', true)->firstOrFail();
    }

    private function newYear(bool $activate = true): AcademicYear
    {
        if ($activate) {
            AcademicYear::query()->update(['is_active' => false]);
        }
        $y = AcademicYear::create([
            'title' => 'Next Session', 'year' => (int) date('Y') + 1,
            'start_date' => (date('Y') + 1).'-01-01', 'end_date' => (date('Y') + 1).'-12-31', 'is_active' => $activate,
        ]);
        Context::flush();

        return $y;
    }

    private function svc(): FeeService
    {
        return app(FeeService::class);
    }

    public function test_only_students_who_still_owe_are_carried_and_for_exactly_what_they_owe(): void
    {
        $owes = $this->student('Owes');
        $a = $this->assignment(1000, $owes);
        $this->pay($a, 300);

        $paid = $this->student('Paid');
        $this->pay($this->assignment(500, $paid), 500);

        $new = $this->newYear();

        $this->assertSame([$owes->id => 700.0], $this->svc()->carryDues($this->old->id));
        $this->assertSame(1, $this->svc()->carryForwardUnpaid($this->old->id, $new->id));

        $row = FeeCarryForward::allYears()->where('student_id', $owes->id)->firstOrFail();
        $this->assertSame($new->id, (int) $row->academic_year_id);
        $this->assertSame($this->old->id, (int) $row->from_year_id);
        $this->assertSame('700.00', (string) $row->amount);
        $this->assertNotNull($row->fee_assignment_id, 'the carried balance is a real fee, not a note beside the ledger');
        $this->assertSame(0, FeeCarryForward::allYears()->where('student_id', $paid->id)->count());
    }

    public function test_the_carried_balance_is_a_normal_fee_in_the_new_year_that_can_be_collected(): void
    {
        $s = $this->student();
        $this->pay($this->assignment(1000, $s), 250);
        $new = $this->newYear();
        $this->svc()->carryForwardUnpaid($this->old->id, $new->id);

        // The new year's ledger and the "who owes" worklist now include it - last year's fee no longer does.
        $ledger = $this->svc()->studentLedger($s->id);
        $this->assertCount(1, $ledger);
        $this->assertSame(750.0, $ledger[0]['balance']['due']);
        $this->assertSame([$s->id => 750.0], $this->svc()->totalDueFor([$s->id]));

        $carried = $ledger[0]['assignment'];
        $this->assertSame('750.00', (string) $carried->amount_override);
        $this->assertSame(0.0, (float) $carried->master->amount, 'the shared fee is only a placeholder; the figure is per student');

        // Collected through the existing pipeline: partial, then settled.
        $this->pay($carried, 200);
        $this->assertSame('partial', $this->svc()->balance($carried->fresh())['status']);
        $this->assertSame(550.0, $this->svc()->balance($carried->fresh())['due']);

        $this->pay($carried->fresh(), 550);
        $b = $this->svc()->balance($carried->fresh());
        $this->assertSame('paid', $b['status']);
        $this->assertEquals(0, $b['due']);
    }

    public function test_running_it_again_does_not_duplicate_and_never_moves_money_already_collected(): void
    {
        $s = $this->student();
        $this->pay($this->assignment(1000, $s), 100);
        $new = $this->newYear();

        $this->assertSame(1, $this->svc()->carryForwardUnpaid($this->old->id, $new->id));
        $this->assertSame(1, $this->svc()->carryForwardUnpaid($this->old->id, $new->id), 'a second run refreshes, it does not duplicate');

        $this->assertSame(1, FeeAssignment::allYears()->where('student_id', $s->id)->where('academic_year_id', $new->id)->count());
        $this->assertSame(1, FeeMaster::allYears()->where('academic_year_id', $new->id)->count());
        $this->assertSame(1, FeeCarryForward::allYears()->where('student_id', $s->id)->count());

        // The cashier starts collecting the carried balance...
        $carried = FeeAssignment::where('student_id', $s->id)->firstOrFail();
        $this->pay($carried, 400);

        // ...so a later run must leave it alone and not count it.
        $this->assertSame(0, $this->svc()->carryForwardUnpaid($this->old->id, $new->id));
        $this->assertSame('900.00', (string) $carried->fresh()->amount_override);
        $this->assertSame(500.0, $this->svc()->balance($carried->fresh())['due']);
    }

    public function test_a_year_cannot_be_carried_into_itself(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->svc()->carryForwardUnpaid($this->old->id, $this->old->id);
    }

    public function test_a_debt_keeps_following_the_student_through_several_years(): void
    {
        $s = $this->student();
        $this->pay($this->assignment(1000, $s), 400);              // owes 600 from year 1
        $y2 = $this->newYear();
        $this->svc()->carryForwardUnpaid($this->old->id, $y2->id); // 600 carried into year 2

        // Year 2 closes with 100 of it paid; the other 500 follows into year 3.
        $this->pay(FeeAssignment::where('student_id', $s->id)->firstOrFail(), 100);
        AcademicYear::query()->update(['is_active' => false]);
        $y3 = AcademicYear::create([
            'title' => 'Year 3', 'year' => (int) date('Y') + 2,
            'start_date' => (date('Y') + 2).'-01-01', 'end_date' => (date('Y') + 2).'-12-31', 'is_active' => true,
        ]);
        Context::flush();

        $this->assertSame([$s->id => 500.0], $this->svc()->carryDues($y2->id));
        $this->assertSame(1, $this->svc()->carryForwardUnpaid($y2->id, $y3->id));
        $this->assertSame([$s->id => 500.0], $this->svc()->totalDueFor([$s->id]));
    }

    public function test_the_previous_dues_fee_is_not_offered_for_assigning_to_a_class(): void
    {
        $s = $this->student();
        $this->assignment(1000, $s);
        $new = $this->newYear();
        $this->svc()->carryForwardUnpaid($this->old->id, $new->id);

        $carryMaster = FeeMaster::firstOrFail();
        $this->assertTrue(str_starts_with((string) FeeType::find($carryMaster->fee_type_id)->code, FeeService::CARRY_TYPE_PREFIX));
        $this->assertSame(0, FeeMaster::assignable()->count(), 'assigning it to a class would only create rows that owe nothing');

        $this->post(route('fees.assign.store'), ['fee_master_id' => $carryMaster->id])->assertNotFound();
    }

    public function test_the_due_date_follows_the_school_setting(): void
    {
        app(\Modules\Foundation\Services\SettingService::class)->set('fees.carry_forward_due_days', 45, 'int', 'fees');
        $this->assignment(800);
        $new = $this->newYear();
        $this->svc()->carryForwardUnpaid($this->old->id, $new->id);

        $this->assertSame(now()->addDays(45)->toDateString(), FeeMaster::firstOrFail()->due_date->toDateString());
    }

    // ---- the screen ----------------------------------------------------------------------------

    public function test_the_screen_previews_who_owes_what_and_who_is_already_carried(): void
    {
        $a = $this->student('Aminul');
        $b = $this->student('Babul');
        $this->pay($this->assignment(1000, $a), 200);
        $this->assignment(600, $b);
        $new = $this->newYear();

        $url = route('fees.carry.index', ['from_year_id' => $this->old->id, 'to_year_id' => $new->id]);
        $this->get($url)->assertOk()->assertSee('Aminul')->assertSee('Babul')->assertSee('800.00')->assertSee('600.00');

        $this->svc()->carryForwardUnpaid($this->old->id, $new->id);
        $this->pay(FeeAssignment::where('student_id', $b->id)->firstOrFail(), 50);

        $this->get($url)->assertOk()
            ->assertSee(__('fr.state_carried'))
            ->assertSee(__('fr.state_collecting'));
    }

    public function test_the_screen_defaults_to_the_previous_year_into_the_active_one(): void
    {
        $s = $this->student('Defaulted');
        $this->assignment(900, $s);
        $this->newYear();

        $this->get(route('fees.carry.index'))->assertOk()->assertSee('Defaulted')->assertSee('900.00');
    }

    public function test_the_store_action_carries_and_reports_how_many(): void
    {
        $this->assignment(700);
        $this->assignment(300);
        $new = $this->newYear();

        $this->post(route('fees.carry.store'), ['from_year_id' => $this->old->id, 'to_year_id' => $new->id])
            ->assertRedirect(route('fees.carry.index', ['from_year_id' => $this->old->id, 'to_year_id' => $new->id]))
            ->assertSessionHas('status', __('fr.carried_n', ['n' => 2]));

        $this->assertSame(2, FeeCarryForward::allYears()->count());
    }

    public function test_the_same_year_twice_is_refused_by_validation(): void
    {
        $this->post(route('fees.carry.store'), ['from_year_id' => $this->old->id, 'to_year_id' => $this->old->id])
            ->assertSessionHasErrors('to_year_id');
    }

    public function test_someone_who_may_not_edit_fee_structures_cannot_carry_forward(): void
    {
        $this->actingAsRole('teacher');

        $this->get(route('fees.carry.index'))->assertForbidden();
        $this->post(route('fees.carry.store'), ['from_year_id' => $this->old->id, 'to_year_id' => $this->old->id + 1])->assertForbidden();
    }
}
