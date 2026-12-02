<?php

namespace Modules\Leave\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\Shift;
use Modules\Leave\Models\StaffShift;
use Modules\Leave\Models\TeacherEvaluation;
use Tests\TestCase;

/** Teacher evaluations and shifts on the shared kit, plus QA HR-1 (duplicates, future dates, shift times, "no shift"). */
class EvaluationShiftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function teacher(string $name = 'Rina', string $mobile = '01711000555'): Staff
    {
        return app(StaffService::class)->create(['first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true]);
    }

    private function evalPayload(Staff $t, array $over = []): array
    {
        return $over + [
            'staff_id' => $t->id, 'term' => 'Term 1', 'evaluation_date' => now()->subDay()->toDateString(), 'remarks' => 'Good',
            'criteria' => [['name' => 'Punctuality', 'score' => 8], ['name' => 'Teaching', 'score' => 6], ['name' => '', 'score' => '']],
        ];
    }

    public function test_an_evaluation_is_scored_and_future_dates_duplicates_and_empty_criteria_are_refused(): void
    {
        $t = $this->teacher();

        $this->post(route('leave.evaluations.store'), $this->evalPayload($t))->assertSessionHasNoErrors();
        $e = TeacherEvaluation::firstOrFail();
        $this->assertSame('7.00', (string) $e->total_score);
        $this->assertCount(2, $e->criteria);

        $this->post(route('leave.evaluations.store'), $this->evalPayload($t, ['evaluation_date' => now()->addDays(3)->toDateString(), 'term' => 'Term 2']))
            ->assertSessionHasErrors('evaluation_date');                                       // future
        $this->post(route('leave.evaluations.store'), $this->evalPayload($t))
            ->assertSessionHasErrors('evaluation_date');                                       // same teacher, term and day
        $this->post(route('leave.evaluations.store'), $this->evalPayload($t, ['term' => 'Term 2', 'criteria' => [['name' => '', 'score' => '']]]))
            ->assertSessionHasErrors('criteria');
        $this->post(route('leave.evaluations.store'), $this->evalPayload($t, ['term' => 'Term 2', 'criteria' => [['name' => 'X', 'score' => 11]]]))
            ->assertSessionHasErrors('criteria.0.score');
        $this->assertSame(1, TeacherEvaluation::count());

        // Editing keeps its own identity; the trash still counts for duplicates.
        $this->put(route('leave.evaluations.update', $e), $this->evalPayload($t, ['remarks' => 'Better']))->assertSessionHasNoErrors();
        $this->assertSame('Better', $e->fresh()->remarks);
        $this->delete(route('leave.evaluations.destroy', $e));
        $this->post(route('leave.evaluations.store'), $this->evalPayload($t))->assertSessionHasErrors('evaluation_date');
    }

    public function test_evaluations_have_the_trash_lifecycle_pages_and_pagination(): void
    {
        $t = $this->teacher();
        foreach (range(1, 12) as $i) {
            TeacherEvaluation::create(['staff_id' => $t->id, 'term' => sprintf('Term %02d', $i), 'evaluation_date' => now()->subDays($i)->toDateString(),
                'criteria' => [['name' => 'A', 'score' => 5]], 'total_score' => 5]);
        }
        $e = TeacherEvaluation::first();

        $this->get(route('leave.evaluations.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–12 of 12');
        $this->get(route('leave.evaluations.create'))->assertOk();
        $this->get(route('leave.evaluations.show', $e))->assertOk()->assertSee($e->term);
        $this->get(route('leave.evaluations.edit', $e))->assertOk();

        $this->delete(route('leave.evaluations.force', $e->id))->assertSessionHas('error');
        $this->delete(route('leave.evaluations.destroy', $e));
        $this->assertSoftDeleted($e);
        $this->get(route('leave.evaluations.index', ['trashed' => 1]))->assertViewHas('evaluations', fn ($p) => $p->total() === 1);
        $this->post(route('leave.evaluations.restore', $e->id));
        $this->assertNotSoftDeleted($e);
        $this->post(route('leave.evaluations.bulk'), ['action' => 'delete', 'ids' => [$e->id]]);
        $this->post(route('leave.evaluations.bulk'), ['action' => 'force', 'ids' => [$e->id]]);
        $this->assertNull(TeacherEvaluation::withTrashed()->find($e->id));
    }

    public function test_shifts_reject_duplicate_names_and_an_end_that_is_not_after_the_start(): void
    {
        $this->post(route('leave.shifts.store'), ['name' => 'Morning', 'start_time' => '08:00', 'end_time' => '14:00', 'is_active' => 1])->assertSessionHasNoErrors();
        $m = Shift::firstOrFail();

        $this->post(route('leave.shifts.store'), ['name' => 'morning', 'start_time' => '09:00', 'end_time' => '15:00'])->assertSessionHasErrors('name');
        $this->post(route('leave.shifts.store'), ['name' => 'Bad', 'start_time' => '14:00', 'end_time' => '08:00'])->assertSessionHasErrors('end_time');
        $this->post(route('leave.shifts.store'), ['name' => 'Same', 'start_time' => '08:00', 'end_time' => '08:00'])->assertSessionHasErrors('end_time');
        $this->post(route('leave.shifts.store'), ['name' => 'Junk', 'start_time' => 'abc', 'end_time' => '25:99'])->assertSessionHasErrors(['start_time', 'end_time']);
        $this->assertSame(1, Shift::count());

        $this->put(route('leave.shifts.update', $m), ['name' => 'Morning', 'start_time' => '07:30', 'end_time' => '13:00', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('07:30', substr($m->fresh()->start_time, 0, 5));
    }

    public function test_assign_shift_has_a_none_option_and_can_be_reassigned_afterwards(): void
    {
        $t = $this->teacher();
        $morning = Shift::create(['name' => 'Morning', 'start_time' => '08:00', 'end_time' => '14:00', 'is_active' => true]);
        $day = Shift::create(['name' => 'Day', 'start_time' => '09:00', 'end_time' => '16:00', 'is_active' => true]);

        $this->get(route('leave.shifts.assign'))->assertOk()->assertSee('Rina');
        $this->get(route('leave.shifts.assign.edit', $t))->assertOk()->assertSee('No shift');

        $this->post(route('leave.shifts.assign.store'), ['staff_id' => $t->id, 'shift_id' => $morning->id])->assertSessionHas('status');
        $this->assertSame($morning->id, StaffShift::where('staff_id', $t->id)->value('shift_id'));

        // "No shift" removes the assignment...
        $this->post(route('leave.shifts.assign.store'), ['staff_id' => $t->id, 'shift_id' => ''])->assertSessionHas('status');
        $this->assertSame(0, StaffShift::where('staff_id', $t->id)->count());

        // ...and a later assignment must not collide with the unique staff_id row it left behind.
        $this->post(route('leave.shifts.assign.store'), ['staff_id' => $t->id, 'shift_id' => $day->id])->assertSessionHasNoErrors();
        $this->assertSame($day->id, StaffShift::where('staff_id', $t->id)->value('shift_id'));
        $this->assertSame(1, StaffShift::withTrashed()->where('staff_id', $t->id)->count());

        // The row's own button takes it away too.
        $this->delete(route('leave.shifts.assign.destroy', $t))->assertSessionHas('status');
        $this->assertSame(0, StaffShift::where('staff_id', $t->id)->count());

        $this->post(route('leave.shifts.assign.store'), ['staff_id' => $t->id, 'shift_id' => 999999])->assertSessionHasErrors('shift_id');
    }

    public function test_shifts_have_the_trash_lifecycle_and_a_shift_in_use_is_protected(): void
    {
        $t = $this->teacher();
        $used = Shift::create(['name' => 'Used', 'start_time' => '08:00', 'end_time' => '14:00', 'is_active' => true]);
        $free = Shift::create(['name' => 'Free', 'start_time' => '10:00', 'end_time' => '16:00', 'is_active' => true]);
        StaffShift::create(['staff_id' => $t->id, 'shift_id' => $used->id]);

        $this->get(route('leave.shifts.index'))->assertOk();
        $this->get(route('leave.shifts.create'))->assertOk();
        $this->get(route('leave.shifts.show', $used))->assertOk()->assertSee('Used');
        $this->get(route('leave.shifts.edit', $used))->assertOk();

        $this->delete(route('leave.shifts.destroy', $used))->assertSessionHas('error');
        $this->post(route('leave.shifts.bulk'), ['action' => 'delete', 'ids' => [$used->id]]);
        $this->assertNotSoftDeleted($used);

        $this->delete(route('leave.shifts.destroy', $free))->assertRedirect();
        $this->assertSoftDeleted($free);
        $this->get(route('leave.shifts.index', ['trashed' => 1]))->assertViewHas('shifts', fn ($p) => $p->total() === 1 && $p->first()->is($free));
        $this->post(route('leave.shifts.restore', $free->id));
        $this->assertNotSoftDeleted($free);
        $this->delete(route('leave.shifts.destroy', $free));
        $this->delete(route('leave.shifts.force', $free->id))->assertSessionHas('status');
        $this->assertNull(Shift::withTrashed()->find($free->id));
    }

    public function test_these_screens_are_closed_to_people_without_the_permission(): void
    {
        $this->actingAsRole('teacher');

        $this->get(route('leave.evaluations.index'))->assertForbidden();
        $this->get(route('leave.shifts.index'))->assertForbidden();
        $this->get(route('leave.shifts.assign'))->assertForbidden();
    }
}
