<?php

namespace Modules\HumanResource\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Access\Enums\Role;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Services\DocumentService;
use Modules\HumanResource\Models\Staff;

/**
 * Staff lifecycle. Each staff member owns a user account carrying a single
 * non-student role (teacher, accountant, librarian, ...). Default password is
 * "password" for demo/dev; production should force a reset.
 */
class StaffService
{
    private const DEFAULT_PASSWORD = 'password';

    public function __construct(private readonly DocumentService $documents) {}

    public function create(array $data): Staff
    {
        return DB::transaction(function () use ($data) {
            $fullName = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));

            $user = User::create([
                'name' => $fullName,
                'username' => $this->uniqueUsername($data['mobile'] ?? $data['email'] ?? null),
                'email' => $data['email'] ?? null,
                'phone' => $data['mobile'] ?? null,
                'photo' => $data['photo'] ?? null,
                'password' => Hash::make(self::DEFAULT_PASSWORD),
                'is_active' => $data['is_active'] ?? true,
            ]);
            $user->syncRoles([$this->role($data)]);

            $staff = Staff::create(
                $this->attributes($data, $fullName, $user->id) + ['staff_no' => $this->nextStaffNo()]
            );

            // Auto-issue a numbered Appointment Letter the moment a staff
            // member is created (mirrors the lazy TC/EXP "Generate" flow,
            // just triggered eagerly here instead of on admin click).
            $appointmentTemplate = CertificateTemplate::where('name', 'Appointment Letter')->first();
            if ($appointmentTemplate) {
                $this->documents->documentNumber($appointmentTemplate, $staff);
            }

            return $staff;
        });
    }

    /**
     * The next free staff number, mirroring how students get an admission_no —
     * without it every printed staff ID card and payroll bank advice showed a
     * blank ID column, because nothing ever populated this field.
     *
     * The column is a varchar (schools may carry legacy alphanumeric codes), so
     * the sequence is taken over numeric-looking values only and existing codes
     * in any other format are left untouched. Trashed rows count too: a deleted
     * staff member's number stays spent rather than being handed to someone
     * else and colliding with an already-printed card.
     */
    private function nextStaffNo(): string
    {
        $max = (int) Staff::withTrashed()
            ->whereRaw("staff_no REGEXP '^[0-9]+$'")
            ->max(DB::raw('CAST(staff_no AS UNSIGNED)'));

        return (string) ($max + 1);
    }

    /**
     * A username free at insert time. StaffController already rejects a
     * duplicate mobile/email with a field error; this is the backstop for
     * callers that skip that validation (seeders, imports), which previously
     * hit `users.users_username_unique` and returned a 500 instead.
     */
    private function uniqueUsername(?string $base): ?string
    {
        $base = trim((string) $base);
        if ($base === '') {
            return null;
        }

        if (! User::where('username', $base)->exists()) {
            return $base;
        }

        for ($i = 2; $i < 1000; $i++) {
            $candidate = $base.'-'.$i;
            if (! User::where('username', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $base.'-'.uniqid();
    }

    public function update(Staff $staff, array $data): Staff
    {
        return DB::transaction(function () use ($staff, $data) {
            $fullName = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));

            $staff->update($this->attributes($data, $fullName, $staff->user_id));

            if ($staff->user) {
                $staff->user->update([
                    'name' => $fullName,
                    'email' => $data['email'] ?? $staff->user->email,
                    'phone' => $data['mobile'] ?? $staff->user->phone,
                    // A staff member marked inactive must not be able to sign in (and the
                    // reverse), otherwise "inactive" is only a label. Only touch it when the
                    // flag was actually submitted.
                    'is_active' => $staff->is_active,
                ] + (! empty($data['photo']) ? ['photo' => $data['photo']] : []));
                $staff->user->syncRoles([$this->role($data)]);
            }

            return $staff;
        });
    }

    public function delete(Staff $staff): void
    {
        DB::transaction(function () use ($staff) {
            $staff->user?->delete();
            $staff->delete();
        });
    }

    private function attributes(array $data, string $fullName, ?int $userId): array
    {
        return (! empty($data['photo']) ? ['photo' => $data['photo']] : []) + [
            'user_id' => $userId,
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'full_name' => $fullName,
            'designation_id' => $data['designation_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'gender_id' => $data['gender_id'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'date_of_joining' => $data['date_of_joining'] ?? null,
            // Always written (null clears it): the field used to be validated but never saved,
            // so a leaving date could be set by a resignation yet never removed again.
            'leaving_date' => $data['leaving_date'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'] ?? null,
            'qualification' => $data['qualification'] ?? null,
            'current_address' => $data['current_address'] ?? null,
            'basic_salary' => $data['basic_salary'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    private function role(array $data): string
    {
        $role = $data['role'] ?? Role::Teacher->value;

        // Never let a staff record be created as a student/parent.
        return in_array($role, [Role::Student->value, Role::Parents->value], true)
            ? Role::Teacher->value
            : $role;
    }
}
