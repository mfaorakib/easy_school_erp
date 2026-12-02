<?php

namespace Modules\HumanResource\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Payroll\Models\SalaryAdvance;
use Tests\TestCase;

/**
 * Staff list/forms on the shared kit: soft delete + trash tab + restore + force, bulk,
 * search/pagination/serial, the new profile route (ST-HR) and the photo upload.
 */
class StaffTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function staff(string $name = 'Zia', ?string $mobile = null): Staff
    {
        return app(StaffService::class)->create([
            'first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true,
        ]);
    }

    public function test_delete_trashes_staff_and_login_then_restore_brings_both_back_and_force_needs_the_trash(): void
    {
        $s = $this->staff('Zia', '01711000111');
        $userId = $s->user_id;

        // Force delete of a live record is refused.
        $this->delete(route('hr.staff.force', $s->id))->assertSessionHas('error');
        $this->assertNotNull(Staff::find($s->id));

        $this->delete(route('hr.staff.destroy', $s))->assertRedirect();
        $this->assertSoftDeleted($s);
        $this->assertSoftDeleted('users', ['id' => $userId]);

        $this->get(route('hr.staff.index'))->assertOk()->assertViewHas('staff', fn ($p) => $p->total() === 0);
        $this->get(route('hr.staff.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('staff', fn ($p) => $p->total() === 1 && $p->first()->is($s));

        $this->post(route('hr.staff.restore', $s->id))->assertRedirect();
        $this->assertNotSoftDeleted($s);
        $this->assertNotSoftDeleted('users', ['id' => $userId]);

        // Trash again, then delete for good: the login goes with it.
        $this->delete(route('hr.staff.destroy', $s));
        $this->delete(route('hr.staff.force', $s->id))->assertSessionHas('status');
        $this->assertNull(Staff::withTrashed()->find($s->id));
        $this->assertNull(User::withTrashed()->find($userId));
    }

    public function test_a_staff_member_with_payroll_records_cannot_be_deleted_forever(): void
    {
        $s = $this->staff();
        SalaryAdvance::create(['staff_id' => $s->id, 'amount' => 500, 'status' => 'pending', 'requested_at' => now()]);

        $this->delete(route('hr.staff.destroy', $s));
        $this->delete(route('hr.staff.force', $s->id))->assertSessionHas('error');

        $this->assertNotNull(Staff::withTrashed()->find($s->id));
        $this->assertSame(1, SalaryAdvance::where('staff_id', $s->id)->count());
    }

    public function test_bulk_delete_restore_and_force(): void
    {
        $a = $this->staff('Aaa');
        $b = $this->staff('Bbb');

        $this->post(route('hr.staff.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('hr.staff.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);
        $this->assertNotSoftDeleted('users', ['id' => $a->user_id]);

        $this->post(route('hr.staff.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(Staff::withTrashed()->find($b->id));

        $this->post(route('hr.staff.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 12) as $i) {
            $this->staff(sprintf('Person%02d', $i));
        }

        // Newest first, so page 2 holds the two oldest people.
        $this->get(route('hr.staff.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Person01')
            ->assertSee('Person02')
            ->assertDontSee('Person12')
            ->assertSee('Showing 11–12 of 12');

        $this->get(route('hr.staff.index', ['q' => 'Person07']))
            ->assertOk()->assertSee('Person07')->assertDontSee('Person08');
    }

    public function test_a_user_without_hr_delete_cannot_trash_or_force_delete(): void
    {
        $s = $this->staff();
        $this->actingAsRole('teacher');

        $this->delete(route('hr.staff.destroy', $s))->assertForbidden();
        $this->post(route('hr.staff.restore', $s->id))->assertForbidden();
        $this->delete(route('hr.staff.force', $s->id))->assertForbidden();
        $this->post(route('hr.staff.bulk'), ['action' => 'delete', 'ids' => [$s->id]])->assertForbidden();
    }

    public function test_you_cannot_delete_your_own_staff_record(): void
    {
        $me = auth()->user();
        $staff = Staff::create(['user_id' => $me->id, 'first_name' => 'Me', 'full_name' => 'Me', 'is_active' => true]);

        $this->delete(route('hr.staff.destroy', $staff))->assertSessionHas('error');
        $this->assertNotSoftDeleted($staff);
    }

    public function test_the_profile_page_exists_at_staff_id_and_the_old_profile_address_redirects(): void
    {
        $s = $this->staff('Profile', '01722000222');

        $this->get('/hr/staff/'.$s->id)->assertOk()->assertSee('Profile');
        $this->get('/hr/staff/'.$s->id.'/profile')->assertRedirect(route('hr.staff.show', $s));
    }

    public function test_a_photo_can_be_uploaded_replaced_and_is_shown(): void
    {
        Storage::fake('public');

        $this->post(route('hr.staff.store'), [
            'first_name' => 'Pic', 'role' => 'teacher', 'mobile' => '01733000333', 'is_active' => 1,
            'photo' => UploadedFile::fake()->image('first.jpg', 80, 80),
        ])->assertSessionHasNoErrors();

        $staff = Staff::firstWhere('first_name', 'Pic');
        $first = $staff->photo;
        $this->assertStringStartsWith('staff/', $first);
        Storage::disk('public')->assertExists($first);
        $this->assertSame($first, $staff->user->photo);

        $this->put(route('hr.staff.update', $staff), [
            'first_name' => 'Pic', 'role' => 'teacher', 'mobile' => '01733000333', 'is_active' => 1,
            'photo' => UploadedFile::fake()->image('second.jpg', 80, 80),
        ])->assertSessionHasNoErrors();

        $staff->refresh();
        $this->assertNotSame($first, $staff->photo);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($staff->photo);

        // A non-image is a field error, not a stored file.
        $this->put(route('hr.staff.update', $staff), [
            'first_name' => 'Pic', 'role' => 'teacher', 'mobile' => '01733000333',
            'photo' => UploadedFile::fake()->create('evil.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('photo');

        $this->get(route('hr.staff.edit', $staff))->assertOk()->assertSee('es-file-preview', false);
    }

    public function test_a_leaving_date_can_be_set_and_cleared_and_never_in_2090(): void
    {
        $s = $this->staff('Leaver', '01744000444');
        $base = ['first_name' => 'Leaver', 'role' => 'teacher', 'mobile' => '01744000444', 'is_active' => 1];

        $this->put(route('hr.staff.update', $s), $base + ['leaving_date' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $this->assertNotNull($s->fresh()->leaving_date);

        // The field used to be validated but never saved — so it could not be removed again.
        $this->put(route('hr.staff.update', $s), $base + ['leaving_date' => ''])->assertSessionHasNoErrors();
        $this->assertNull($s->fresh()->leaving_date);

        $this->put(route('hr.staff.update', $s), $base + ['leaving_date' => '2090-01-01'])->assertSessionHasErrors('leaving_date');
    }

    public function test_making_a_staff_member_inactive_switches_their_login_off_and_back_on(): void
    {
        $s = $this->staff('Toggle', '01755000555');
        $base = ['first_name' => 'Toggle', 'role' => 'teacher', 'mobile' => '01755000555'];

        $this->put(route('hr.staff.update', $s), $base);   // checkbox absent = unticked
        $this->assertFalse($s->fresh()->is_active);
        $this->assertFalse($s->user->fresh()->is_active);

        $this->put(route('hr.staff.update', $s), $base + ['is_active' => 1]);
        $this->assertTrue($s->user->fresh()->is_active);
    }
}
