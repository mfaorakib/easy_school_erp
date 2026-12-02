<?php

namespace Modules\HumanResource\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\ResignationService;
use Modules\HumanResource\Services\StaffService;
use Tests\TestCase;

/**
 * QA RS-1 / ST-HR: approving a resignation must end the person's access, a staff member
 * cannot hold two approved resignations or have one approved twice, dates are sane, HR can
 * file / edit one, and the list is on the shared kit.
 */
class ResignationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function staff(string $name = 'Kamrul', string $mobile = '01711000999'): Staff
    {
        return app(StaffService::class)->create(['first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true]);
    }

    private function resignation(Staff $s, string $status = 'pending'): ResignationApplication
    {
        return ResignationApplication::create([
            'staff_id' => $s->id, 'intended_last_day' => now()->addDays(10)->toDateString(),
            'reason' => 'Moving', 'status' => $status,
        ]);
    }

    public function test_approving_switches_the_login_off_signs_them_out_and_stamps_the_staff_record(): void
    {
        config(['session.driver' => 'database']);
        $s = $this->staff();
        $user = $s->user;
        $user->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 'abc123', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        $r = $this->resignation($s);

        $this->post(route('hr.resignations.review', $r), ['status' => 'approved'])->assertSessionHas('status');

        $this->assertSame('approved', $r->fresh()->status);
        $this->assertFalse($s->fresh()->is_active);
        $this->assertSame($r->intended_last_day->toDateString(), $s->fresh()->leaving_date->toDateString());
        $this->assertFalse($user->fresh()->is_active);            // can no longer sign in
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());   // open sessions ended
    }

    public function test_rejecting_leaves_the_person_working_and_logged_in(): void
    {
        $s = $this->staff();
        $r = $this->resignation($s);

        $this->post(route('hr.resignations.review', $r), ['status' => 'rejected', 'review_note' => 'Please stay']);

        $this->assertSame('rejected', $r->fresh()->status);
        $this->assertTrue($s->fresh()->is_active);
        $this->assertTrue($s->user->fresh()->is_active);
    }

    public function test_an_already_reviewed_resignation_cannot_be_approved_or_rejected_again(): void
    {
        $r = $this->resignation($this->staff());

        $this->post(route('hr.resignations.review', $r), ['status' => 'approved'])->assertSessionHas('status');
        $at = $r->fresh()->reviewed_at;

        $this->post(route('hr.resignations.review', $r), ['status' => 'approved'])->assertSessionHas('error');
        $this->post(route('hr.resignations.review', $r), ['status' => 'rejected'])->assertSessionHas('error');
        $this->assertSame('approved', $r->fresh()->status);
        $this->assertEquals($at, $r->fresh()->reviewed_at);
    }

    public function test_two_approved_resignations_for_one_staff_member_are_refused(): void
    {
        $s = $this->staff();
        $first = $this->resignation($s);
        $second = $this->resignation($s);   // legacy data: two pending ones

        $this->post(route('hr.resignations.review', $first), ['status' => 'approved'])->assertSessionHas('status');
        $this->post(route('hr.resignations.review', $second), ['status' => 'approved'])->assertSessionHas('error');

        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame(1, ResignationApplication::where('staff_id', $s->id)->where('status', 'approved')->count());
    }

    public function test_a_new_application_is_refused_while_one_is_pending_or_approved(): void
    {
        $s = $this->staff();
        $service = app(ResignationService::class);
        $service->apply($s->id, now()->addDays(5)->toDateString(), 'one');

        $this->expectException(ValidationException::class);
        $service->apply($s->id, now()->addDays(6)->toDateString(), 'two');
    }

    public function test_hr_can_file_and_edit_a_resignation_and_the_pages_exist(): void
    {
        $s = $this->staff();

        $this->get('/hr/resignations/create')->assertOk();

        $this->post(route('hr.resignations.store'), ['staff_id' => $s->id, 'intended_last_day' => '2090-01-01'])
            ->assertSessionHasErrors('intended_last_day');
        $this->post(route('hr.resignations.store'), ['staff_id' => $s->id, 'intended_last_day' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('intended_last_day');

        $day = now()->addDays(30)->toDateString();
        $this->post(route('hr.resignations.store'), ['staff_id' => $s->id, 'intended_last_day' => $day, 'reason' => 'Family'])
            ->assertSessionHasNoErrors()->assertRedirect(route('hr.resignations.index'));

        $r = ResignationApplication::firstOrFail();
        $this->assertSame('pending', $r->status);

        $this->get(route('hr.resignations.show', $r))->assertOk()->assertSee('Family');
        $this->get(route('hr.resignations.edit', $r))->assertOk();
        $this->put(route('hr.resignations.update', $r), ['intended_last_day' => now()->addDays(40)->toDateString(), 'reason' => 'Changed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Changed', $r->fresh()->reason);

        // Once decided, it can't be edited any more.
        $this->post(route('hr.resignations.review', $r), ['status' => 'rejected']);
        $this->get(route('hr.resignations.edit', $r))->assertRedirect(route('hr.resignations.show', $r));
    }

    public function test_trash_lifecycle_pagination_and_the_approved_record_is_kept(): void
    {
        $pending = $this->resignation($this->staff('Pen', '01700000001'));
        $approvedStaff = $this->staff('App', '01700000002');
        $approved = $this->resignation($approvedStaff);
        $this->post(route('hr.resignations.review', $approved), ['status' => 'approved']);

        // An approved resignation is part of the employment record: not deletable.
        $this->delete(route('hr.resignations.destroy', $approved))->assertSessionHas('error');
        $this->assertNotSoftDeleted($approved);
        $this->post(route('hr.resignations.bulk'), ['action' => 'delete', 'ids' => [$approved->id]]);
        $this->assertNotSoftDeleted($approved);

        $this->delete(route('hr.resignations.destroy', $pending))->assertRedirect();
        $this->assertSoftDeleted($pending);
        $this->get(route('hr.resignations.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('resignations', fn ($p) => $p->total() === 1 && $p->first()->is($pending));

        $this->post(route('hr.resignations.restore', $pending->id));
        $this->assertNotSoftDeleted($pending);

        $this->delete(route('hr.resignations.force', $pending->id))->assertSessionHas('error');   // live: refused
        $this->delete(route('hr.resignations.destroy', $pending));
        $this->delete(route('hr.resignations.force', $pending->id))->assertSessionHas('status');
        $this->assertNull(ResignationApplication::withTrashed()->find($pending->id));

        $this->get(route('hr.resignations.index', ['status' => 'approved']))->assertOk()
            ->assertViewHas('resignations', fn ($p) => $p->total() === 1);
    }

    public function test_a_user_without_hr_permissions_is_kept_out(): void
    {
        $r = $this->resignation($this->staff());
        $this->actingAsRole('teacher');

        $this->get(route('hr.resignations.index'))->assertForbidden();
        $this->post(route('hr.resignations.review', $r), ['status' => 'approved'])->assertForbidden();
        $this->delete(route('hr.resignations.destroy', $r))->assertForbidden();
    }

    public function test_a_session_that_is_still_open_is_signed_out_once_the_account_is_switched_off(): void
    {
        $s = $this->staff('Open', '01700055555');
        $this->actingAs($s->user);
        $this->get(route('staffportal.dashboard'))->assertOk();

        // HR approves their resignation while they are still logged in.
        $s->user->forceFill(['is_active' => false])->save();

        $this->get(route('staffportal.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
