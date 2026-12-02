<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - fee_payments / stipend_disbursements.idempotency_key: a per-form token so only a
 *   genuine double submit is collapsed into one row (QA F-1 / ST-A) — two real
 *   instalments of the same size on the same day are two rows.
 * - void_reason: money rows are never silently removed; a void (soft delete) says why.
 * - student_fines.waived_at / waive_reason: a pending fine can be waived (cancelled
 *   with a reason) instead of only being collected (QA FN-1).
 * - Defensive: any Fees table that somehow lacks deleted_at gets it (soft delete everywhere).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $t) {
            if (! Schema::hasColumn('fee_payments', 'idempotency_key')) {
                $t->string('idempotency_key', 64)->nullable()->unique();
            }
            if (! Schema::hasColumn('fee_payments', 'void_reason')) {
                $t->string('void_reason', 255)->nullable();
            }
        });

        Schema::table('stipend_disbursements', function (Blueprint $t) {
            if (! Schema::hasColumn('stipend_disbursements', 'idempotency_key')) {
                $t->string('idempotency_key', 64)->nullable()->unique();
            }
            if (! Schema::hasColumn('stipend_disbursements', 'void_reason')) {
                $t->string('void_reason', 255)->nullable();
            }
        });

        Schema::table('student_fines', function (Blueprint $t) {
            if (! Schema::hasColumn('student_fines', 'waived_at')) {
                $t->timestamp('waived_at')->nullable();
            }
            if (! Schema::hasColumn('student_fines', 'waive_reason')) {
                $t->string('waive_reason', 255)->nullable();
            }
            if (! Schema::hasColumn('student_fines', 'void_reason')) {
                $t->string('void_reason', 255)->nullable();
            }
        });

        foreach (['fee_groups', 'fee_types', 'fee_discounts', 'fee_masters', 'fee_assignments', 'fee_payments',
            'fee_carry_forwards', 'fee_payment_intents', 'fee_receipt_templates', 'student_fines',
            'stipend_programs', 'stipend_awards', 'stipend_disbursements'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
            }
        }
    }

    public function down(): void
    {
        Schema::table('fee_payments', function (Blueprint $t) {
            if (Schema::hasColumn('fee_payments', 'idempotency_key')) {
                $t->dropUnique(['idempotency_key']);
                $t->dropColumn('idempotency_key');
            }
            if (Schema::hasColumn('fee_payments', 'void_reason')) {
                $t->dropColumn('void_reason');
            }
        });
        Schema::table('stipend_disbursements', function (Blueprint $t) {
            if (Schema::hasColumn('stipend_disbursements', 'idempotency_key')) {
                $t->dropUnique(['idempotency_key']);
                $t->dropColumn('idempotency_key');
            }
            if (Schema::hasColumn('stipend_disbursements', 'void_reason')) {
                $t->dropColumn('void_reason');
            }
        });
        Schema::table('student_fines', function (Blueprint $t) {
            foreach (['waived_at', 'waive_reason', 'void_reason'] as $c) {
                if (Schema::hasColumn('student_fines', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
