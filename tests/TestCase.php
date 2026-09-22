<?php

namespace Tests;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Access\Database\Seeders\AccessDatabaseSeeder;
use Modules\Foundation\Models\AcademicYear;
use Spatie\Permission\PermissionRegistrar;

/**
 * Base for every test.
 *
 * Almost nothing in this system works without two things existing first: the
 * roles/permissions table (every controller is gated on a permission) and an
 * active academic year (56 models carry a global scope that reads it). Both
 * are set up here so a test can get straight to the behaviour it is about.
 */
abstract class TestCase extends BaseTestCase
{
    /** Seed roles + permissions and an active year. Call from tests using RefreshDatabase. */
    protected function seedCore(): void
    {
        $this->seed(AccessDatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Context caches the active year id in a static, which survives the
        // per-test database rebuild - so without this a later test stamps
        // records with a year id that no longer exists.
        Context::flush();

        if (! AcademicYear::query()->where('is_active', true)->exists()) {
            AcademicYear::query()->create([
                'title' => 'Test Session',
                'year' => (int) date('Y'),
                'start_date' => date('Y').'-01-01',
                'end_date' => date('Y').'-12-31',
                'is_active' => true,
            ]);

            Context::flush();
        }
    }

    /**
     * A class + section to admit students into.
     *
     * admit() enrols as part of the same transaction, so every admission test
     * needs a real class/section pair to point at.
     *
     * @return array{class_id:int, section_id:int}
     */
    protected function classAndSection(): array
    {
        $class = SchoolClass::query()->firstOrCreate(
            ['name' => 'Test Class'],
            ['is_active' => true]
        );

        $section = Section::query()->firstOrCreate(
            ['name' => 'A'],
            ['is_active' => true]
        );

        return ['class_id' => $class->id, 'section_id' => $section->id];
    }

    /** A signed-in user holding the given role. */
    protected function actingAsRole(string $role): User
    {
        $user = User::query()->create([
            'name' => ucfirst($role).' Tester',
            'username' => $role.'-tester',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }
}
