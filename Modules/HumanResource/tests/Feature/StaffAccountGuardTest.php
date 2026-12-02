<?php

namespace Modules\HumanResource\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Enums\Role as RoleEnum;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/**
 * The staff form is not a back door around the user-management rules (QA PE-1): a staff record
 * whose login is a super admin can only be opened, edited or removed by a super admin.
 */
class StaffAccountGuardTest extends TestCase
{
    use RefreshDatabase;

    private Staff $superStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $super = User::query()->create(['name' => 'Boss', 'username' => 'boss', 'password' => bcrypt('password'), 'is_active' => true]);
        $super->assignRole(RoleEnum::SuperAdmin->value);

        $this->superStaff = Staff::query()->create([
            'user_id' => $super->id, 'first_name' => 'Boss', 'full_name' => 'Boss', 'staff_no' => '900', 'is_active' => true,
        ]);
    }

    public function test_an_admin_cannot_open_edit_or_delete_a_super_admins_staff_record(): void
    {
        $this->actingAsRole('admin');

        $this->get(route('hr.staff.edit', $this->superStaff))->assertForbidden();
        $this->put(route('hr.staff.update', $this->superStaff), ['first_name' => 'Hijack', 'role' => 'teacher'])->assertForbidden();
        $this->delete(route('hr.staff.destroy', $this->superStaff))->assertForbidden();

        $this->assertTrue($this->superStaff->fresh()->user->isSuperAdmin());
        $this->assertNull($this->superStaff->fresh()->deleted_at);
    }

    public function test_a_super_admin_may_open_it(): void
    {
        $this->actingAsRole('super-admin');

        $this->get(route('hr.staff.edit', $this->superStaff))->assertOk();
    }
}
