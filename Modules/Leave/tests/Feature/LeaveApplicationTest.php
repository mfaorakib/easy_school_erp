<?php

namespace Modules\Leave\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Tests\TestCase;

/**
 * Staff leave applications: the trash contract for administrators, the applicant's own
 * View / Edit / Delete while pending, and QA M-9 (the balance is checked when applying).
 */
class LeaveApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    private function staff(string $name = 'Nasrin', string $mobile = '01711000321'): Staff
    {
        return app(StaffService::class)->create(['first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true]);
    }

    private function type(int $days = 5, string $name = 'Casual'): LeaveType
    {
        return LeaveType::create(['name' => $name, 'days_allowed' => $days, 'is_active' => true]);
    }

    private function application(Staff $s, LeaveType $t, int $startsInDays = 3, int $days = 2, string $status = 'pending'): LeaveApplication
    {
        return LeaveApplication::create([
            'staff_id' => $s->id, 'leave_type_id' => $t->id,
            'from_date' => now()->addDays($startsInDays)->toDateString(),
            'to_date' => now()->addDays($startsInDays + $days - 1)->toDateString(),
            'days' => $days, 'reason' => 'Family', 'status' => $status,
        ]);
    }

    private function payload(Staff $s, LeaveType $t, int $startsInDays, int $days): array
    {
        return [
            'staff_id' => $s->id, 'leave_type_id' => $t->id,
            'from_date' => now()->addDays($startsInDays)->toDateString(),
            'to_date' => now()->addDays($startsInDays + $days - 1)->toDateString(),
            'reason' => 'Family',
        ];
    }

    public function test_the_balance_is_checked_when_applying_and_pending_days_count(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->staff();
        $t = $this->type(5);

        // 86 days against a 5-day quota (the QA case): refused with a field error, nothing saved.
        $this->post(route('leave.applications.store'), $this->payload($s, $t, 2, 86))->assertSessionHasErrors('to_date');
        $this->assertSame(0, LeaveApplication::count());

        $this->post(route('leave.applications.store'), $this->payload($s, $t, 2, 3))->assertSessionHasNoErrors();
        $this->assertSame(1, LeaveApplication::count());

        // 3 days are still waiting for approval, so 3 more would exceed the 5-day quota.
        $this->post(route('leave.applications.store'), $this->payload($s, $t, 20, 3))->assertSessionHasErrors('to_date');
        $this->post(route('leave.applications.store'), $this->payload($s, $t, 20, 2))->assertSessionHasNoErrors();
        $this->assertSame(2, LeaveApplication::count());
    }

    public function test_overlap_ancient_dates_and_the_end_before_the_start_are_refused(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->staff();
        $t = $this->type(30);
        $this->application($s, $t, 3, 4);

        $this->post(route('leave.applications.store'), $this->payload($s, $t, 5, 3))->assertSessionHasErrors('from_date');

        $this->post(route('leave.applications.store'), ['from_date' => '2020-01-01', 'to_date' => '2020-01-02'] + $this->payload($s, $t, 30, 1))
            ->assertSessionHasErrors('from_date');
        $this->post(route('leave.applications.store'), ['to_date' => now()->addDays(40)->toDateString()] + $this->payload($s, $t, 60, 1))
            ->assertSessionHasErrors('to_date');
    }

    public function test_an_administrator_has_the_whole_trash_lifecycle_and_bulk(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->staff();
        $t = $this->type(30);
        $a = $this->application($s, $t, 3, 1);
        $b = $this->application($s, $t, 10, 1);

        $this->delete(route('leave.applications.force', $a->id))->assertSessionHas('error');   // live: refused

        $this->delete(route('leave.applications.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route('leave.applications.index'))->assertOk()->assertViewHas('applications', fn ($p) => $p->total() === 1);
        $this->get(route('leave.applications.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('applications', fn ($p) => $p->total() === 1 && $p->first()->is($a));

        $this->post(route('leave.applications.restore', $a->id));
        $this->assertNotSoftDeleted($a);

        $this->post(route('leave.applications.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->post(route('leave.applications.bulk'), ['action' => 'force', 'ids' => [$a->id, $b->id]]);
        $this->assertNull(LeaveApplication::withTrashed()->find($a->id));
        $this->assertNull(LeaveApplication::withTrashed()->find($b->id));
    }

    public function test_the_applicant_can_view_edit_and_withdraw_a_pending_application_only(): void
    {
        $me = $this->staff('Me', '01711000001');
        $other = $this->staff('Other', '01711000002');
        $t = $this->type(30);
        $mine = $this->application($me, $t, 3, 2);
        $theirs = $this->application($other, $t, 3, 2);

        $this->actingAs($me->user);   // a teacher: leave.view + leave.apply, not leave.approve

        $this->get(route('leave.applications.index'))->assertOk()
            ->assertViewHas('applications', fn ($p) => $p->total() === 1 && $p->first()->is($mine))
            ->assertSee('title="'.__('ui.view').'"', false)
            ->assertSee('title="'.__('ui.edit').'"', false);
        $this->get(route('leave.applications.show', $mine))->assertOk()->assertSee('Family');
        $this->get(route('leave.applications.show', $theirs))->assertForbidden();
        $this->get(route('leave.applications.edit', $theirs))->assertForbidden();

        $this->get(route('leave.applications.edit', $mine))->assertOk();
        $this->put(route('leave.applications.update', $mine), [
            'leave_type_id' => $t->id, 'from_date' => now()->addDays(3)->toDateString(),
            'to_date' => now()->addDays(5)->toDateString(), 'reason' => 'Changed my mind',
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, $mine->fresh()->days);
        $this->assertSame('Changed my mind', $mine->fresh()->reason);

        // Trash tab / restore / force / bulk belong to the administrators.
        $this->get(route('leave.applications.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('applications', fn ($p) => $p->total() === 1);
        $this->post(route('leave.applications.restore', $mine->id))->assertForbidden();
        $this->delete(route('leave.applications.force', $mine->id))->assertForbidden();
        $this->post(route('leave.applications.bulk'), ['action' => 'delete', 'ids' => [$mine->id]])->assertForbidden();
        $this->delete(route('leave.applications.destroy', $theirs))->assertForbidden();

        $this->delete(route('leave.applications.destroy', $mine))->assertSessionHas('status');
        $this->assertSoftDeleted($mine);

        // Once approved, an applicant can neither edit nor withdraw it.
        $done = $this->application($me, $t, 30, 1, 'approved');
        $this->get(route('leave.applications.edit', $done))->assertRedirect(route('leave.applications.show', $done));
        $this->delete(route('leave.applications.destroy', $done))->assertSessionHas('error');
        $this->assertNotSoftDeleted($done);
    }

    public function test_review_approves_once_and_never_over_the_balance(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->staff();
        $t = $this->type(3);
        $a = $this->application($s, $t, 3, 3);

        $this->get(route('leave.approvals.index'))->assertOk()->assertSee('Nasrin');
        $this->get(route('leave.approvals.show', $a))->assertOk();

        $this->post(route('leave.approvals.review', $a), ['status' => 'approved'])->assertSessionHas('status');
        $this->assertSame('approved', $a->fresh()->status);

        $this->post(route('leave.approvals.review', $a), ['status' => 'rejected'])->assertSessionHas('error');
        $this->assertSame('approved', $a->fresh()->status);

        // Quota already used up: a stray pending application can no longer be approved.
        $extra = $this->application($s, $t, 20, 2);
        $this->post(route('leave.approvals.review', $extra), ['status' => 'approved'])->assertSessionHas('error');
        $this->assertSame('pending', $extra->fresh()->status);
    }

    public function test_the_balance_sheet_page_lists_the_types(): void
    {
        $this->actingAsRole('super-admin');
        $s = $this->staff();
        $this->type(7, 'Sick');

        $this->get(route('leave.balance'))->assertOk();
        $this->get(route('leave.balance', ['staff_id' => $s->id]))->assertOk()->assertSee('Sick');
    }
}
