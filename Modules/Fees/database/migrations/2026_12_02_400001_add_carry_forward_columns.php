<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Makes a carried-forward balance a REAL fee the student owes in the new year.
 *
 * Until now `fee_carry_forwards` was a note beside the ledger: nothing created it,
 * nothing could be paid against it and none of it counted towards a student's due,
 * so once a year was closed its unpaid fees simply fell out of every ledger, due
 * list and reminder.
 *
 * - fee_assignments.amount_override: the amount THIS student owes, when it differs
 *   from the fee's own amount. A carried balance is different for every student, so
 *   it rides on one shared "Previous dues" fee with a per-student amount rather than
 *   on one throw-away fee per student. NULL (every existing row) = use the fee's amount.
 * - fee_carry_forwards.fee_assignment_id: the fee created for that balance, so the
 *   carry-forward row and the ledger entry stay one thing: collecting, receipts,
 *   accounting, voids, refunds and reminders all come from the existing pipeline.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fee_assignments', 'amount_override')) {
            Schema::table('fee_assignments', function (Blueprint $table) {
                $table->decimal('amount_override', 12, 2)->nullable()->after('status');
            });
        }

        if (! Schema::hasColumn('fee_carry_forwards', 'fee_assignment_id')) {
            Schema::table('fee_carry_forwards', function (Blueprint $table) {
                $table->foreignId('fee_assignment_id')->nullable()->after('student_id')
                    ->constrained('fee_assignments')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fee_carry_forwards', 'fee_assignment_id')) {
            Schema::table('fee_carry_forwards', function (Blueprint $table) {
                $table->dropConstrainedForeignId('fee_assignment_id');
            });
        }

        if (Schema::hasColumn('fee_assignments', 'amount_override')) {
            Schema::table('fee_assignments', function (Blueprint $table) {
                $table->dropColumn('amount_override');
            });
        }
    }
};
