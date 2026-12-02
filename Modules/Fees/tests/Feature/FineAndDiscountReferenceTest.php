<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Models\ActivityLog;
use Modules\AcademicCore\Services\StudentTimelineService;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Services\StudentFineService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/**
 * "Reference / recommended by": a free-text, optional note (any person's name, up to 150 characters) kept when a
 * fine is imposed, adjusted or waived and when a discount is applied to a student's fee - next to the reason,
 * wherever the reason is shown - together with WHO acted. The audit trail records the reference and reason
 * changes of a fine and every discount applied or removed.
 */
class FineAndDiscountReferenceTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function impose(array $over = [], $student = null)
    {
        $student ??= $this->student('Referred Kid');

        return $this->post(route('fees.fines.store'), $over + ['student_id' => $student->id, 'reason' => 'Late to class', 'amount' => 60]);
    }

    // ------------------------------------------------------------------ imposing

    public function test_a_fine_keeps_the_reference_it_was_imposed_on_and_shows_it_wherever_the_reason_is(): void
    {
        $student = $this->student('Referred Kid');
        $this->impose(['reference_name' => '  Mr. Karim, class teacher  '], $student)->assertSessionHasNoErrors();

        $fine = StudentFine::firstOrFail();
        $this->assertSame('Mr. Karim, class teacher', $fine->reference_name, 'trimmed');
        $this->assertSame(auth()->id(), (int) $fine->imposed_by);

        $this->get(route('fees.fines.index'))->assertOk()->assertSee('Mr. Karim, class teacher')->assertSee(__('p12.reference_short'));
        $this->get(route('fees.fines.show', $fine))->assertOk()->assertSee('Mr. Karim, class teacher')->assertSee(__('p12.reference_name'));
        $this->get(route('fees.fines.edit', $fine))->assertOk()->assertSee('name="reference_name"', false)->assertSee('Mr. Karim, class teacher');

        // the receipt prints the reason, so it prints the reference too
        $this->post(route('fees.fines.collect', $fine))->assertSessionHas('status');
        $this->get(route('fees.fines.receipt', $fine))->assertOk()->assertSee('Mr. Karim, class teacher');

        // the student profile's fees tab and timeline
        $fees = $this->get(route('academic.students.show', ['student' => $student->id, 'tab' => 'fees', 'year' => 'all']))->assertOk();
        $fees->assertSee('Mr. Karim, class teacher');
        $details = app(StudentTimelineService::class)->events($student, ['type' => 'fees'], auth()->user())->pluck('detail')->filter()->implode(' | ');
        $this->assertStringContainsString('Mr. Karim, class teacher', $details);
    }

    public function test_the_reference_is_optional_and_limited_to_150_characters(): void
    {
        $student = $this->student();

        $this->impose([], $student)->assertSessionHasNoErrors();
        $this->impose(['reference_name' => ''], $student)->assertSessionHasNoErrors();
        $this->impose(['reference_name' => '   '], $student)->assertSessionHasNoErrors();
        $this->assertSame(3, StudentFine::count());
        $this->assertSame(0, StudentFine::whereNotNull('reference_name')->count(), 'nothing / blank / spaces = no reference');

        $this->impose(['reference_name' => str_repeat('a', 150)], $student)->assertSessionHasNoErrors();
        $this->assertSame(150, mb_strlen(StudentFine::latest('id')->first()->reference_name));

        $this->impose(['reference_name' => str_repeat('a', 151)], $student)->assertSessionHasErrors('reference_name');
        $this->assertSame(4, StudentFine::count(), 'the over-long one was not saved');

        // Bengali and Arabic names are counted in characters, not bytes
        $this->impose(['reference_name' => str_repeat('আ', 150)], $student)->assertSessionHasNoErrors();
        $this->impose(['reference_name' => str_repeat('ع', 151)], $student)->assertSessionHasErrors('reference_name');
        $this->assertSame(5, StudentFine::count());
    }

    // ------------------------------------------------------------------ adjusting

    public function test_adjusting_a_fine_can_change_its_reference_and_the_audit_log_records_who_and_what(): void
    {
        $student = $this->student();
        $this->impose(['reference_name' => 'Mr. Karim'], $student);
        $fine = StudentFine::firstOrFail();

        $this->put(route('fees.fines.update', $fine), [
            'reason' => 'Late to class (second time)', 'amount' => 90, 'fine_date' => today()->toDateString(), 'reference_name' => 'Mrs. Rahima',
        ])->assertSessionHasNoErrors();

        $fine = $fine->fresh();
        $this->assertSame('Mrs. Rahima', $fine->reference_name);
        $this->assertSame('Late to class (second time)', $fine->reason);

        $log = ActivityLog::where('action', 'student_fine.updated')->where('subject_id', $fine->id)->latest('id')->firstOrFail();
        $this->assertSame(auth()->id(), (int) $log->causer_id, 'who adjusted it');
        $this->assertSame('Mrs. Rahima', $log->properties['changes']['reference_name']);
        $this->assertSame('Late to class (second time)', $log->properties['changes']['reason']);
        $this->assertEquals(90.0, (float) $log->properties['changes']['amount']);

        // clearing it removes it
        $this->put(route('fees.fines.update', $fine), ['reason' => 'x', 'amount' => 90, 'fine_date' => today()->toDateString(), 'reference_name' => ''])->assertSessionHasNoErrors();
        $this->assertNull($fine->fresh()->reference_name);

        $this->put(route('fees.fines.update', $fine), ['reason' => 'x', 'amount' => 90, 'reference_name' => str_repeat('b', 151)])->assertSessionHasErrors('reference_name');
    }

    // ------------------------------------------------------------------ waiving

    public function test_a_waiver_has_its_own_reference_and_records_who_waived_it(): void
    {
        $student = $this->student();
        $this->impose(['reference_name' => 'Mr. Karim'], $student);
        $fine = StudentFine::firstOrFail();

        $this->post(route('fees.fines.waive', $fine), ['reason' => 'Apologised', 'reference_name' => 'Principal Hasan'])->assertSessionHasNoErrors();

        $fine = $fine->fresh();
        $this->assertSame('waived', $fine->status());
        $this->assertSame('Mr. Karim', $fine->reference_name, 'imposed on one person\'s word...');
        $this->assertSame('Principal Hasan', $fine->waive_reference_name, '...waived on another\'s');
        $this->assertSame(auth()->id(), (int) $fine->waived_by);
        $this->assertSame(auth()->id(), (int) $fine->imposed_by);

        $show = $this->get(route('fees.fines.show', $fine))->assertOk();
        $show->assertSee('Mr. Karim')->assertSee('Principal Hasan')->assertSee(__('p12.waived_by'))->assertSee('Apologised');
        $this->get(route('fees.fines.index'))->assertOk()->assertSee('Principal Hasan');
        $this->get(route('academic.students.show', ['student' => $student->id, 'tab' => 'fees', 'year' => 'all']))->assertOk()->assertSee('Principal Hasan');

        $log = ActivityLog::where('action', 'student_fine.updated')->where('subject_id', $fine->id)->latest('id')->firstOrFail();
        $this->assertSame(auth()->id(), (int) $log->causer_id);
        $this->assertSame('Principal Hasan', $log->properties['changes']['waive_reference_name']);
        $this->assertSame('Apologised', $log->properties['changes']['waive_reason']);
    }

    public function test_the_waiver_reference_is_optional_and_limited_too(): void
    {
        $this->impose();
        $fine = StudentFine::firstOrFail();

        $this->post(route('fees.fines.waive', $fine), ['reason' => 'ok', 'reference_name' => str_repeat('c', 151)])->assertSessionHasErrors('reference_name');
        $this->assertSame('pending', $fine->fresh()->status());

        $this->post(route('fees.fines.waive', $fine), ['reason' => 'ok'])->assertSessionHasNoErrors();
        $fine = $fine->fresh();
        $this->assertSame('waived', $fine->status());
        $this->assertNull($fine->waive_reference_name);
        $this->assertSame(auth()->id(), (int) $fine->waived_by);
    }

    // ------------------------------------------------------------------ discounts

    public function test_a_discount_keeps_its_reference_who_applied_it_and_shows_it_where_the_reason_is(): void
    {
        $student = $this->student('Reduced Kid');
        $a = $this->assignment(1000, $student);
        $d = $this->discount(['name' => 'Staff child', 'amount_type' => 'fixed', 'amount' => 200]);

        $this->post(route('fees.assignments.discounts.attach', $a), [
            'fee_discount_id' => $d->id, 'reason' => 'Parent works here', 'reference_name' => 'Mr. Aziz, accounts',
        ])->assertSessionHasNoErrors();

        $row = DB::table('fee_assignment_discount')->where('fee_assignment_id', $a->id)->first();
        $this->assertSame('Mr. Aziz, accounts', $row->reference_name);
        $this->assertSame('Parent works here', $row->reason);
        $this->assertSame(auth()->id(), (int) $row->applied_by);

        $this->get(route('fees.collect.index', ['student_id' => $student->id, 'assignment_id' => $a->id]))->assertOk()
            ->assertSee('Parent works here')->assertSee('Mr. Aziz, accounts')->assertSee(__('p12.applied_by'));
        $this->get(route('fees.discounts.show', $d))->assertOk()->assertSee('Mr. Aziz, accounts');
        $this->get(route('academic.students.show', ['student' => $student->id, 'tab' => 'overview']))->assertOk();
        $details = app(StudentTimelineService::class)->events($student, ['type' => 'fees'], auth()->user())->pluck('detail')->filter()->implode(' | ');
        $this->assertStringContainsString('Mr. Aziz, accounts', $details, 'the timeline waiver event');

        // applying the same discount again updates the note, it does not duplicate the row
        $this->post(route('fees.assignments.discounts.attach', $a), ['fee_discount_id' => $d->id, 'reason' => 'Still true', 'reference_name' => 'Mrs. Banu'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('fee_assignment_discount')->where('fee_assignment_id', $a->id)->count());
        $this->assertSame('Mrs. Banu', DB::table('fee_assignment_discount')->where('fee_assignment_id', $a->id)->value('reference_name'));
    }

    public function test_the_discount_reference_is_optional_and_limited(): void
    {
        $a = $this->assignment(1000);
        $d = $this->discount(['amount_type' => 'fixed', 'amount' => 100]);
        $url = route('fees.assignments.discounts.attach', $a);

        $this->post($url, ['fee_discount_id' => $d->id, 'reason' => 'x', 'reference_name' => str_repeat('d', 151)])->assertSessionHasErrors('reference_name');
        $this->assertSame(0, DB::table('fee_assignment_discount')->count());

        $this->post($url, ['fee_discount_id' => $d->id, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('fee_assignment_discount')->value('reference_name'));

        $this->post($url, ['fee_discount_id' => $d->id, 'reason' => 'x', 'reference_name' => str_repeat('d', 150)])->assertSessionHasNoErrors();
        $this->assertSame(150, mb_strlen(DB::table('fee_assignment_discount')->value('reference_name')));

        // the reason is still required
        $this->post($url, ['fee_discount_id' => $d->id, 'reference_name' => 'Someone'])->assertSessionHasErrors('reason');
    }

    public function test_applying_and_removing_a_discount_are_in_the_audit_log(): void
    {
        $a = $this->assignment(1000);
        $d = $this->discount(['name' => 'Merit', 'amount_type' => 'fixed', 'amount' => 100]);

        $this->post(route('fees.assignments.discounts.attach', $a), ['fee_discount_id' => $d->id, 'reason' => 'Top of class', 'reference_name' => 'Head teacher'])->assertSessionHasNoErrors();

        $applied = ActivityLog::where('action', 'fee_assignment.discount_applied')->where('subject_id', $a->id)->firstOrFail();
        $this->assertSame(auth()->id(), (int) $applied->causer_id);
        $this->assertSame('Top of class', $applied->properties['reason']);
        $this->assertSame('Head teacher', $applied->properties['reference_name']);
        $this->assertSame($d->id, $applied->properties['fee_discount_id']);
        $this->assertSame($a->student_id, $applied->properties['student_id']);

        $this->delete(route('fees.assignments.discounts.detach', [$a, $d]))->assertSessionHasNoErrors();
        $removed = ActivityLog::where('action', 'fee_assignment.discount_removed')->where('subject_id', $a->id)->firstOrFail();
        $this->assertSame(auth()->id(), (int) $removed->causer_id);
        $this->assertSame($d->id, $removed->properties['fee_discount_id']);
    }

    public function test_the_services_still_work_without_a_reference(): void
    {
        $a = $this->assignment(1000);
        $d = $this->discount(['amount_type' => 'fixed', 'amount' => 100]);

        app(FeeService::class)->attachDiscount($a, $d, 'sibling', auth()->user());
        $this->assertNull(DB::table('fee_assignment_discount')->value('reference_name'));

        $fine = app(StudentFineService::class)->impose($a->student, 'Late', 10);
        $this->assertNull($fine->reference_name);
        app(StudentFineService::class)->waive($fine, 'forgiven');
        $this->assertNull($fine->fresh()->waive_reference_name);
        $this->assertSame(auth()->id(), (int) $fine->fresh()->waived_by);
    }
}
