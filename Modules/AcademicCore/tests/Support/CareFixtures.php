<?php

namespace Modules\AcademicCore\Tests\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentActivity;
use Modules\AcademicCore\Models\StudentContact;
use Modules\AcademicCore\Models\StudentHealthVisit;
use Modules\AcademicCore\Models\StudentMeasurement;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Models\StudentPickupLog;
use Modules\AcademicCore\Models\StudentVaccination;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Spatie\Permission\PermissionRegistrar;

/** Shared set-up of the student-care tests: students, users holding exact permissions, and valid form payloads per record type. */
trait CareFixtures
{
    /** kind (route segment) => model class */
    protected function careModels(): array
    {
        return [
            'visits' => StudentHealthVisit::class,
            'meetings' => StudentMeeting::class,
            'activities' => StudentActivity::class,
            'contacts' => StudentContact::class,
            'vaccinations' => StudentVaccination::class,
            'measurements' => StudentMeasurement::class,
            'pickups' => StudentPickupLog::class,
        ];
    }

    protected function admitStudent(string $name = 'Care Student', array $extra = []): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $extra + $this->classAndSection());
    }

    /** A signed-in user holding exactly these permissions (no role). */
    protected function actingAsWith(array $permissions, string $username = 'care-tester'): User
    {
        $user = User::query()->create([
            'name' => ucfirst($username),
            'username' => $username,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }

    /** A valid POST body for one record type. */
    protected function carePayload(string $kind, array $override = []): array
    {
        $today = now()->toDateString();

        $base = match ($kind) {
            'visits' => ['visited_on' => $today, 'complaint' => 'Headache after PT', 'action_taken' => 'Rested 20 minutes', 'sent_home' => 0, 'guardian_informed' => 0],
            'meetings' => ['meeting_on' => $today, 'kind' => 'parent_meeting', 'summary' => 'Discussed attendance', 'attendees' => 'Mother'],
            'activities' => ['kind' => 'club', 'title' => 'Science Club', 'activity_date' => $today, 'position' => 'Member'],
            'contacts' => ['name' => 'Rahim Uddin', 'relation' => 'Uncle', 'phone' => '01711000001', 'is_emergency' => 1, 'can_pickup' => 1, 'priority' => 1],
            'vaccinations' => ['vaccine' => 'MR', 'dose_no' => 1, 'given_on' => $today],
            'measurements' => ['measured_on' => $today, 'height_cm' => 120, 'weight_kg' => 25],
            'pickups' => ['picked_up_at' => now()->format('Y-m-d\TH:i'), 'picked_up_by' => 'A Neighbour', 'reason' => 'Fever'],
        };

        return $override + $base;
    }

    /** Create one record through the real form (POST), the way a user does, and return the saved row. */
    protected function createCare(string $kind, Student $student, array $override = []): Model
    {
        $this->post(route('academic.students.care.'.$kind.'.store', $student), $this->carePayload($kind, $override))
            ->assertSessionHasNoErrors();

        return ($this->careModels()[$kind])::query()->where('student_id', $student->id)->latest('id')->firstOrFail();
    }

    protected function storeUrl(string $kind, Student $student): string
    {
        return route('academic.students.care.'.$kind.'.store', $student);
    }
}
