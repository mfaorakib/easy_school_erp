<?php

namespace Modules\Access\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Access\Enums\Role as RoleEnum;
use Modules\Access\Support\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Seeds every permission in PermissionRegistry, then gives each of the 9
 * fixed roles a sensible starting set — the new Role & Permission admin UI
 * is exactly where a school fine-tunes these afterwards.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionRegistry::keys() as $key) {
            Permission::firstOrCreate(['name' => $key, 'guard_name' => 'web']);
        }

        $all = PermissionRegistry::keys();

        $defaults = [
            RoleEnum::SuperAdmin->value => $all,
            // Everything except managing roles/permissions themselves (reserved for super-admin).
            RoleEnum::Admin->value => array_values(array_diff($all, ['roles.create', 'roles.edit', 'roles.delete'])),
            RoleEnum::Teacher->value => [
                'dashboard.view', 'academic.view', 'students.view',
                // Their own class routine, and the exam schedule: both were 403 for a teacher (QA G-1).
                'timetable.view', 'examination.view',
                'attendance.student.view', 'attendance.student.mark',
                'leave.view', 'leave.apply',
                'homework.view', 'homework.create', 'homework.edit', 'homework.evaluate',
                'lesson.view', 'lesson.create', 'lesson.edit',
                'download_center.view',
                'online_exam.view', 'online_exam.create', 'online_exam.edit',
                'examination.marks.enter', 'examination.results.view',
                'communication.view', 'chat.use',
                'behaviour.view', 'behaviour.create',
                // Meeting notes and clubs / awards (not confidential notes; health data stays read-only).
                'studentcare.view', 'studentcare.create', 'studentcare.edit',
                'qbank.view', 'qbank.create', 'qbank.edit',
            ],
            RoleEnum::Accountant->value => [
                'dashboard.view', 'reports.view',
                'fees.view', 'fees.collect', 'fees.discounts.apply', 'fees.fines.manage', 'fees.intents.confirm',
                // Voiding a receipt moves money back out of the books: the accountant's job, kept apart from fees.masters.delete.
                'fees.void',
                'fees.masters.view', 'fees.masters.create', 'fees.masters.edit',
                'accounting.view', 'accounting.create', 'accounting.edit',
                // The accountant is who actually hands out stipend money.
                'stipends.view', 'stipends.manage', 'stipends.disburse',
                'payroll.view', 'wallet.view',
                'assets.view', 'assets.masters.view',
            ],
            RoleEnum::Receptionist->value => [
                'dashboard.view',
                // The front desk looks students up when a family visits (QA G-3).
                'students.view',
                'front_office.view', 'front_office.create', 'front_office.edit',
                'communication.view', 'communication.notices',
                'documents.generate',
            ],
            RoleEnum::Librarian->value => [
                'dashboard.view', 'library.view', 'library.create', 'library.edit', 'library.issue',
            ],
            RoleEnum::Driver->value => [
                'dashboard.view', 'transport.view',
            ],
            // `online_exam.take` is what the whole StudentExamController is
            // gated on — without it a student gets 403 on their own exams.
            RoleEnum::Student->value => ['dashboard.view', 'online_exam.take'],
            RoleEnum::Parents->value => ['dashboard.view'],
        ];

        // The super admin holds EVERY permission, always (there is no blanket bypass in the
        // gate). Adding the ones it lacks is purely additive, so it can never undo a school's
        // tuning, and it is what makes a permission added in a release usable straight away.
        $super = Role::where('name', RoleEnum::SuperAdmin->value)->first();
        if ($super) {
            $super->givePermissionTo(array_values(array_diff($all, $super->permissions()->pluck('name')->all())));
        }

        foreach ($defaults as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->first();

            if (! $role) {
                continue;
            }

            // Only ever SEED a role — never re-impose the defaults on one a
            // school has already tuned. This seeder runs on every container
            // boot (docker/entrypoint.sh), and syncPermissions() is a full
            // replace, so the previous behaviour silently undid every change
            // made in the Role & Permission screen on the next deploy or
            // restart. A role that already carries permissions is left alone.
            if ($role->permissions()->exists()) {
                continue;
            }

            $role->syncPermissions($permissions);
        }
    }
}
