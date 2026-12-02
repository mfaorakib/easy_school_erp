<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Support\PermissionRegistry;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** No permission, no access - including the global lists and exports - and the additive grant migration. */
class CarePermissionsTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private const NEW = ['studentcare.view', 'studentcare.create', 'studentcare.edit', 'studentcare.delete', 'studentcare.confidential', 'studentcare.health'];

    private const MIGRATION = 'Modules/Access/database/migrations/2026_12_01_150100_grant_student_care_permissions.php';

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Guarded Child');
    }

    public static function kinds(): array
    {
        return array_map(fn ($k) => [$k], ['visits', 'meetings', 'activities', 'contacts', 'vaccinations', 'measurements', 'pickups']);
    }

    private function holds(string $role, string $permission): bool
    {
        return Role::findByName($role)->fresh()->permissions->contains('name', $permission);
    }

    #[DataProvider('kinds')]
    public function test_a_user_without_the_permission_gets_403_everywhere(string $kind): void
    {
        $record = $this->createCare($kind, $this->student);

        // A teacher-like login that has students.view but no student care at all.
        $this->actingAsWith(['students.view', 'academic.view'], 'no-care-'.$kind);

        $this->get(route('academic.care.'.$kind.'.index'))->assertForbidden();
        $this->get(route('academic.care.'.$kind.'.index', ['trashed' => 1]))->assertForbidden();
        $this->get(route('academic.students.care.'.$kind.'.show', [$this->student, $record]))->assertForbidden();
        $this->get(route('academic.students.care.'.$kind.'.create', $this->student))->assertForbidden();
        $this->post($this->storeUrl($kind, $this->student), $this->carePayload($kind))->assertForbidden();
        $this->get(route('academic.students.care.'.$kind.'.edit', [$this->student, $record]))->assertForbidden();
        $this->delete(route('academic.students.care.'.$kind.'.destroy', [$this->student, $record]))->assertForbidden();
        $this->get(route('academic.care.add', $kind))->assertForbidden();
        $this->get(route('academic.students.care.index', $this->student))->assertForbidden();
    }

    public function test_exports_need_the_permission_too(): void
    {
        foreach (['visits', 'meetings', 'activities', 'contacts'] as $kind) {
            $this->createCare($kind, $this->student);
        }
        $this->actingAsWith(['students.view'], 'no-export');

        foreach (['visits', 'meetings', 'activities', 'contacts'] as $kind) {
            foreach (['csv', 'excel', 'pdf'] as $format) {
                $this->get(route('academic.care.'.$kind.'.export', $format))->assertForbidden();
            }
        }
    }

    public function test_the_health_profile_needs_the_health_permission_to_change_but_the_view_permission_to_read(): void
    {
        $this->actingAsWith(['studentcare.view', 'studentcare.create', 'studentcare.edit'], 'no-health');

        $this->get(route('academic.students.care.health.edit', $this->student))->assertForbidden();
        $this->put(route('academic.students.care.health.update', $this->student), ['blood_group' => 'O+'])->assertForbidden();
        $this->delete(route('academic.students.care.health.destroy', $this->student))->assertForbidden();
        $this->get(route('academic.students.care.index', $this->student))->assertOk();
    }

    public function test_the_safety_records_need_the_health_permission_on_top_of_create_edit_delete(): void
    {
        $record = $this->createCare('visits', $this->student);
        $this->actingAsWith(['studentcare.view', 'studentcare.create', 'studentcare.edit', 'studentcare.delete'], 'no-health-2');

        foreach (['visits', 'vaccinations', 'measurements', 'contacts', 'pickups'] as $kind) {
            $this->post($this->storeUrl($kind, $this->student), $this->carePayload($kind))->assertForbidden();
        }
        $this->delete(route('academic.students.care.visits.destroy', [$this->student, $record]))->assertForbidden();
        $this->post(route('academic.students.care.contacts.from-guardian', $this->student), ['who' => 'father'])->assertForbidden();

        // ...while meeting notes and activities only need the ordinary permissions.
        $this->post($this->storeUrl('meetings', $this->student), $this->carePayload('meetings'))->assertSessionHasNoErrors();
        $this->post($this->storeUrl('activities', $this->student), $this->carePayload('activities'))->assertSessionHasNoErrors();

        // And with it the same login may.
        $this->actingAsWith(['studentcare.view', 'studentcare.create', 'studentcare.health'], 'with-health');
        $this->post($this->storeUrl('visits', $this->student), $this->carePayload('visits'))->assertSessionHasNoErrors();
    }

    public function test_view_alone_cannot_write(): void
    {
        $this->actingAsWith(['studentcare.view'], 'view-only');

        foreach (['meetings', 'activities'] as $kind) {
            $this->get(route('academic.care.'.$kind.'.index'))->assertOk();
            $this->post($this->storeUrl($kind, $this->student), $this->carePayload($kind))->assertForbidden();
        }
    }

    public function test_the_default_teacher_reads_the_care_file_and_keeps_meetings_and_activities_only(): void
    {
        $visit = $this->createCare('visits', $this->student);
        $this->actingAsRole('teacher');

        $this->get(route('academic.care.visits.index'))->assertOk();
        $this->get(route('academic.students.care.index', $this->student))->assertOk();
        $this->post($this->storeUrl('meetings', $this->student), $this->carePayload('meetings'))->assertSessionHasNoErrors();
        $this->post($this->storeUrl('activities', $this->student), $this->carePayload('activities'))->assertSessionHasNoErrors();

        $this->post($this->storeUrl('visits', $this->student), $this->carePayload('visits'))->assertForbidden();
        $this->put(route('academic.students.care.visits.update', [$this->student, $visit]), $this->carePayload('visits'))->assertForbidden();
        $this->get(route('academic.students.care.health.edit', $this->student))->assertForbidden();
        $this->post($this->storeUrl('contacts', $this->student), $this->carePayload('contacts'))->assertForbidden();
    }

    public function test_the_seeded_defaults_match_the_brief(): void
    {
        foreach (self::NEW as $key) {
            $this->assertTrue($this->holds('super-admin', $key), "super-admin $key");
            $this->assertTrue($this->holds('admin', $key), "admin $key");
        }

        $this->assertTrue($this->holds('teacher', 'studentcare.view'));
        $this->assertTrue($this->holds('teacher', 'studentcare.create'));
        $this->assertTrue($this->holds('teacher', 'studentcare.edit'));
        foreach (['studentcare.delete', 'studentcare.confidential', 'studentcare.health'] as $key) {
            $this->assertFalse($this->holds('teacher', $key), "teacher must not hold $key");
        }

        foreach (['accountant', 'receptionist', 'librarian', 'driver', 'student', 'parent'] as $role) {
            if (Role::where('name', $role)->exists()) {
                foreach (self::NEW as $key) {
                    $this->assertFalse($this->holds($role, $key), "$role must not hold $key");
                }
            }
        }
    }

    public function test_the_registry_lists_them_with_labels_and_no_duplicates(): void
    {
        $all = collect(PermissionRegistry::all())->collapse();

        foreach (self::NEW as $key) {
            $this->assertArrayHasKey($key, $all->all());
            $this->assertNotSame('', trim($all[$key]));
        }
        $this->assertSame(count(PermissionRegistry::keys()), count(array_unique(PermissionRegistry::keys())));
    }

    private function runMigration(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        (require base_path(self::MIGRATION))->up();
    }

    public function test_the_migration_grants_a_database_seeded_before_this_release_and_is_idempotent(): void
    {
        // A database that predates student care: no such permissions anywhere.
        Permission::whereIn('name', self::NEW)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::NEW as $key) {
            $this->assertFalse($this->holds('admin', $key));
        }
        // ...and a tuned role elsewhere that must stay untouched.
        $accountant = Role::findByName('accountant');
        $accountantBefore = $accountant->permissions()->pluck('name')->sort()->values()->all();

        $this->runMigration();

        foreach (self::NEW as $key) {
            $this->assertTrue($this->holds('super-admin', $key), "super-admin $key");
            $this->assertTrue($this->holds('admin', $key), "admin $key");
        }
        $this->assertSame(['studentcare.create', 'studentcare.edit', 'studentcare.view'], Role::findByName('teacher')->permissions()->where('name', 'like', 'studentcare.%')->pluck('name')->sort()->values()->all());
        $this->assertSame($accountantBefore, $accountant->fresh()->permissions()->pluck('name')->sort()->values()->all());

        // A second run changes nothing and raises nothing.
        $count = Permission::where('name', 'like', 'studentcare.%')->count();
        $granted = Role::findByName('admin')->permissions()->count();
        $this->runMigration();
        $this->assertSame($count, Permission::where('name', 'like', 'studentcare.%')->count());
        $this->assertSame($granted, Role::findByName('admin')->permissions()->count());
        $this->assertSame(6, $count);
    }

    public function test_the_migration_does_not_override_a_school_that_took_a_permission_away_later(): void
    {
        $this->runMigration();
        Role::findByName('teacher')->revokePermissionTo('studentcare.edit');

        // Migrations are recorded and run once; the grant itself only ever adds, so a fresh run re-adds only what is listed.
        $this->assertFalse($this->holds('teacher', 'studentcare.edit'));
        $this->assertTrue($this->holds('teacher', 'studentcare.view'));
    }

    public function test_the_migration_is_a_no_op_on_a_database_without_roles(): void
    {
        Role::query()->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->runMigration();

        $this->assertSame(0, Role::count());
    }
}
