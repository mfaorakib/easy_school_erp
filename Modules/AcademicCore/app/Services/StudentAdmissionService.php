<?php

namespace Modules\AcademicCore\Services;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\Access\Enums\Role;
use Modules\Foundation\Services\SettingService;
use Modules\Foundation\Support\IdPattern;

/**
 * Student admission (the reference system SmStudentAdmissionController::store).
 *  - creates a role=student user (default password 123456)
 *  - resolves/creates the guardian (+ role=parent user)
 *  - auto admission number (max + 1) when not supplied
 *  - a formatted `unique_id` (admin-configurable pattern — see generateUniqueId())
 *  - enrols the student for the active year via EnrollmentService (is_default=1)
 *
 * Shared by both entry points: the admin "walk-in" form (StudentController) and
 * Modules\Admission's confirm flow (a pending public application becoming a
 * real student) — so every student gets the same id scheme regardless of route.
 */
class StudentAdmissionService
{
    private const DEFAULT_PASSWORD = '123456';

    private const DEFAULT_ID_FORMAT = 'STU-{YYYY}-{SEQ:4}';

    /** Optional profile columns an edit form may send (all of them, or none when the caller is an API/test). */
    private const PROFILE_FIELDS = ['religion_id', 'blood_group_id', 'birth_registration_no', 'previous_school', 'current_address', 'permanent_address'];

    public function __construct(
        private readonly EnrollmentService $enrollment,
        private readonly SettingService $settings,
    ) {}

    /**
     * bcrypt is deliberately slow (~0.3s at 12 rounds) and a confirm creates up to
     * two accounts with the same starting password: hash it once and reuse it
     * instead of paying for it per account.
     */
    private function defaultPasswordHash(): string
    {
        return self::$defaultHash ??= Hash::make(self::DEFAULT_PASSWORD);
    }

    private static ?string $defaultHash = null;

    public function admit(array $data): Student
    {
        return DB::transaction(function () use ($data) {
            $yearId = Context::academicYearId();
            $fullName = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));

            $guardian = $this->resolveGuardian($data);

            $admissionNo = $data['admission_no']
                ?? $this->nextAdmissionNo();

            $uniqueId = $data['unique_id'] ?? $this->generateUniqueId();

            $user = User::create([
                'name' => $fullName,
                'username' => $this->uniqueUsername($data['mobile'] ?? $data['email'] ?? (string) $admissionNo),
                'email' => $data['email'] ?? null,
                'phone' => $data['mobile'] ?? null,
                'password' => $this->defaultPasswordHash(),
                'is_active' => true,
            ]);
            $user->assignRole(Role::Student->value);

            $student = Student::create([
                'user_id' => $user->id,
                'guardian_id' => $guardian?->id,
                'admission_no' => $admissionNo,
                'unique_id' => $uniqueId,
                'admission_date' => $data['admission_date'] ?? now()->toDateString(),
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'full_name' => $fullName,
                'gender_id' => $data['gender_id'] ?? null,
                'religion_id' => $data['religion_id'] ?? null,
                'blood_group_id' => $data['blood_group_id'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'] ?? null,
                'photo' => $data['photo'] ?? null,
                // Confirming a public application passes the address the
                // applicant typed; it was being dropped here, so every student
                // admitted that way had a blank address.
                'current_address' => $data['current_address'] ?? null,
                'permanent_address' => $data['permanent_address'] ?? null,
                'birth_registration_no' => $data['birth_registration_no'] ?? null,
                'previous_school' => $data['previous_school'] ?? null,
                'student_category_id' => $data['student_category_id'] ?? null,
                'student_group_id' => $data['student_group_id'] ?? null,
                'admission_year_id' => $yearId,
                'is_active' => true,
            ]);

            $this->enrollment->enroll(
                studentId: $student->id,
                classId: $data['class_id'],
                sectionId: $data['section_id'],
                yearId: $yearId,
                rollNo: $data['roll_no'] ?? null,
                isDefault: true,
                isPromote: false,
            );

            return $student;
        });
    }

    /**
     * Corrects an already-admitted student's own profile fields (name, DOB,
     * contact info, category/group, photo) plus their guardian's contact
     * details. Deliberately does NOT touch class/section/roll or admission_no
     * — moving a student between classes is what promotion is for, and
     * changing admission_no here would desync it from any already-printed
     * ID cards/receipts. Only updates the guardian record shared with any
     * siblings, so editing one child's guardian phone number also corrects
     * it for brothers/sisters linked to the same Guardian row.
     */
    public function update(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $fullName = trim(($data['first_name'] ?? $student->first_name).' '.($data['last_name'] ?? $student->last_name));

            $student->update([
                'first_name' => $data['first_name'] ?? $student->first_name,
                'last_name' => $data['last_name'] ?? null,
                'full_name' => $fullName,
                'gender_id' => $data['gender_id'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'] ?? null,
                'photo' => $data['photo'] ?? $student->photo,
                'student_category_id' => $data['student_category_id'] ?? null,
                'student_group_id' => $data['student_group_id'] ?? null,
            ] + array_intersect_key($data, array_flip(self::PROFILE_FIELDS)));

            if ($student->user) {
                $student->user->update([
                    'name' => $fullName,
                    'email' => $data['email'] ?? $student->user->email,
                    'phone' => $data['mobile'] ?? $student->user->phone,
                ]);
            }

            if ($student->guardian && (isset($data['guardian_name']) || isset($data['guardian_mobile']) || isset($data['guardian_email']) || isset($data['guardian_relation']) || isset($data['father_name']) || isset($data['mother_name']))) {
                $student->guardian->update(array_filter([
                    'guardian_name' => $data['guardian_name'] ?? null,
                    'guardian_mobile' => $data['guardian_mobile'] ?? null,
                    'guardian_email' => $data['guardian_email'] ?? null,
                    'guardian_relation' => $data['guardian_relation'] ?? null,
                    // The board data sheet asks for both parents' names.
                    'father_name' => $data['father_name'] ?? null,
                    'mother_name' => $data['mother_name'] ?? null,
                ], fn ($v) => $v !== null));
            }

            // Roll number lives on the enrolment, not the student, so it is
            // corrected through the same enroll() call admission uses — which
            // keeps the one-roll-per-slot check and the multiple_roll setting
            // in a single place. Class/section stay as they are: this reissues
            // the SAME record ($recordId), it does not move the student.
            if (array_key_exists('roll_no', $data) && $data['roll_no'] !== null) {
                $record = $student->liveRecord()->first();

                if ($record) {
                    $this->enrollment->enroll(
                        studentId: $student->id,
                        classId: (int) $record->class_id,
                        sectionId: (int) $record->section_id,
                        yearId: (int) $record->academic_year_id,
                        rollNo: (int) $data['roll_no'],
                        isDefault: (bool) $record->is_default,
                        isPromote: (bool) $record->is_promote,
                        recordId: $record->id,
                    );
                }
            }

            return $student->refresh();
        });
    }

    /**
     * The next free admission number. Deleted (or soft-deleted) students still
     * hold their old `users.username`, so a bare `max() + 1` can hand back a
     * number whose username row still exists — the insert then died with a
     * duplicate-key 500. Counting trashed rows too keeps the sequence moving
     * forward instead of reusing a number that was already spent.
     */
    private function nextAdmissionNo(): int
    {
        $numbers = Student::withTrashed()
            ->whereNotNull('admission_no')
            ->pluck('admission_no')
            ->map(fn ($n) => (int) $n)
            ->filter(fn ($n) => $n > 0);

        $used = $numbers->flip();
        $max = (int) ($numbers->max() ?? 0);

        // Same lowest-hole-first rule as the unique_id sequence, so the two
        // stay in step: a student admitted into a gap gets the matching
        // admission_no and unique_id rather than one of each.
        for ($n = 1; $n <= $max; $n++) {
            if (! $used->has($n)) {
                return $n;
            }
        }

        return $max + 1;
    }

    /**
     * A username guaranteed free at insert time. Two students sharing a phone
     * number (siblings) or a recycled admission number used to hit the
     * `users.users_username_unique` index and 500; now the second one simply
     * gets a "-2" suffix. Controllers still validate mobile/email so the
     * common duplicate gets a proper field error — this is the last-resort
     * guard for the cases validation cannot see (generated numbers, the
     * public admission-confirm path).
     */
    private function uniqueUsername(string $base): string
    {
        $base = trim($base) !== '' ? trim($base) : 'user';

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

    /**
     * The next formatted unique student ID, per the admin-configured pattern
     * (Foundation setting `admission.id_format`, e.g. "STU-{YYYY}-{SEQ:4}").
     *
     * Counting rows ("how many students already have one" + 1) was wrong: a
     * count can never exceed the highest sequence already issued, so the very
     * first gap in the series — a soft-deleted student, a failed insert, an
     * id typed in by hand — made this recompute an id that was already taken
     * and 500 on the UNIQUE index, blocking every admission from then on.
     * Take max+1 over ALL rows instead (withTrashed(): a trashed student still
     * holds its unique_id under that index), then step forward past anything
     * still occupied, the same last-resort loop uniqueUsername() uses.
     */
    public function generateUniqueId(): string
    {
        $pattern = $this->settings->get('admission.id_format', self::DEFAULT_ID_FORMAT);
        $seq = $this->nextUniqueIdSeq();

        for ($i = 0; $i < 1000; $i++) {
            $candidate = IdPattern::format($pattern, (int) date('Y'), $seq + $i);

            if (! Student::withTrashed()->where('unique_id', $candidate)->exists()) {
                return $candidate;
            }
        }

        return IdPattern::format($pattern, (int) date('Y'), $seq + 1000);
    }

    /**
     * Highest sequence already issued, + 1.
     *
     * The sequence is read back out of the stored ids rather than from a
     * counter, so it survives a changed id_format pattern: only the trailing
     * run of digits is significant, which is what {SEQ:N} renders.
     */
    private function nextUniqueIdSeq(): int
    {
        $used = [];
        $max = 0;

        foreach (Student::withTrashed()->whereNotNull('unique_id')->pluck('unique_id') as $id) {
            if (preg_match('/(\d+)\D*$/', (string) $id, $m)) {
                $n = (int) $m[1];
                $used[$n] = true;
                $max = max($max, $n);
            }
        }

        // Fill the lowest hole first, so a sequence that already lost numbers
        // (a deleted student, a failed insert) closes up instead of counting
        // past them forever. Falls through to max+1 when there is no hole.
        for ($n = 1; $n <= $max; $n++) {
            if (! isset($used[$n])) {
                return $n;
            }
        }

        return $max + 1;
    }

    /** Reuse an existing guardian (by id, else by mobile/email), else create one (+ parent user). */
    private function resolveGuardian(array $data): ?Guardian
    {
        if (! empty($data['guardian_id'])) {
            return Guardian::find($data['guardian_id']);
        }

        $name = $data['guardian_name'] ?? null;
        $mobile = $data['guardian_mobile'] ?? null;
        $email = $data['guardian_email'] ?? null;

        if (! $name && ! $mobile && ! $email) {
            return null;
        }

        // Siblings: the public admission form has no guardian_id to pass, so a
        // second child used to mint a SECOND guardian — and a second parent user
        // whose username got a "-2" suffix to dodge the unique index. The parent
        // then signed in with their own phone number and saw only one of their
        // children, with no way to reach the other. Matching on the contact
        // details they actually typed keeps one family on one account.
        $existing = $this->findGuardianByContact($mobile, $email);

        if ($existing) {
            return $existing;
        }

        $user = User::create([
            'name' => $name ?? 'Guardian',
            'username' => $this->uniqueUsername($mobile ?? $email ?? 'guardian'),
            'email' => $email,
            'phone' => $mobile,
            'password' => $this->defaultPasswordHash(),
            'is_active' => true,
        ]);
        $user->assignRole(Role::Parents->value);

        return Guardian::create([
            'user_id' => $user->id,
            'guardian_name' => $name,
            'guardian_mobile' => $mobile,
            'guardian_email' => $email,
            'guardian_relation' => $data['guardian_relation'] ?? null,
            'father_name' => $data['father_name'] ?? null,
            'mother_name' => $data['mother_name'] ?? null,
            'is_active' => true,
        ]);
    }

    /**
     * An existing guardian with this exact mobile or email, if any.
     *
     * Mobile is checked first because it is what a Bangladeshi admission form
     * actually collects (and what the parent later signs in with); email is the
     * fallback for the schools that collect it instead. Blank values never
     * match, so two applications that simply left the field empty are not
     * merged into one family. Only guardians that still have a usable login are
     * reused -- a soft-deleted parent user would hand the new child an account
     * nobody can sign in to.
     */
    private function findGuardianByContact(?string $mobile, ?string $email): ?Guardian
    {
        $mobile = trim((string) $mobile);
        $email = trim((string) $email);

        if ($mobile === '' && $email === '') {
            return null;
        }

        return Guardian::query()
            ->whereHas('user')
            ->where(function ($q) use ($mobile, $email) {
                if ($mobile !== '') {
                    $q->orWhere('guardian_mobile', $mobile);
                }

                if ($email !== '') {
                    $q->orWhere('guardian_email', $email);
                }
            })
            ->first();
    }
}
