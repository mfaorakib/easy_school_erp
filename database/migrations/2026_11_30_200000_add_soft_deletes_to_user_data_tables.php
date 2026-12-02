<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete everywhere (QA item X-2): the tables below hold data a user can
 * remove from a screen but had no `deleted_at`, so removal was either impossible
 * or a hard delete with no way back.
 *
 * Deliberately NOT included: logs and audit trails (activity_logs, biometric_logs,
 * document_generation_logs), pure join tables (model_has_*, role_has_permissions,
 * class_teacher_members, chat_group_members, route_vehicle, fee_assignment_discount)
 * and framework tables (cache, jobs, sessions, migrations, notifications ...).
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'alumni',
        'asset_categories',
        'asset_locations',
        'assets',
        'biometric_devices',
        'biometric_enrollments',
        'chat_blocks',
        'class_teacher_assignments',
        'document_issuances',
        'exam_seat_assignments',
        'exam_seat_plan_rooms',
        'fee_payment_intents',
        'fee_receipt_templates',
        'lesson_topics',
        'lessons',
        'marks',
        'online_exam_answers',
        'payslip_items',
        'qb_licenses',
        'qb_paper_templates',
        'qb_pdf_uploads',
        'question_options',
        'staff_shifts',
        'subject_assignments',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropSoftDeletes();
                });
            }
        }
    }
};
