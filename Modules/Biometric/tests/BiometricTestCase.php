<?php

namespace Modules\Biometric\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Biometric\Models\BiometricDevice;
use Modules\HumanResource\Models\Staff;
use Modules\QuestionBank\Services\LicenseService;
use Tests\TestCase;

/**
 * Shared set-up for the Biometric tests: roles, an active year, a signed-in
 * super-admin, and the 'biometric' licence switched on (the module's routes sit
 * behind license:biometric, which reads the same qb_licenses table - without a
 * row every URL is a 403).
 */
abstract class BiometricTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCore();
        $this->actingAsRole('super-admin');
        app(LicenseService::class)->activate('biometric');
    }

    protected function device(array $overrides = []): BiometricDevice
    {
        return BiometricDevice::create($overrides + [
            'name' => 'Staff Gate',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'comm_key' => 0,
            'sync_interval_minutes' => 15,
            'is_active' => true,
        ]);
    }

    /** An active staff member (staff.user_id is NOT NULL, so each needs a user). */
    protected function staffMember(string $first = 'Teacher'): Staff
    {
        $user = User::query()->create([
            'name' => "{$first} One",
            'username' => strtolower($first).'-'.uniqid(),
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        return Staff::create([
            'user_id' => $user->id, 'first_name' => $first, 'last_name' => 'One',
            'full_name' => "{$first} One", 'basic_salary' => 1000, 'is_active' => true,
        ]);
    }

    /** A valid device form post; override any field. */
    protected function devicePost(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Main Gate',
            'ip_address' => '192.168.1.50',
            'port' => 4370,
            'comm_key' => 0,
            'sync_interval_minutes' => 15,
        ];
    }
}
