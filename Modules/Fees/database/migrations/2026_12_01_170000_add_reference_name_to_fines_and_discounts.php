<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A free-text "Reference" (who recommended it: any person's name, optional, up to 150 characters) on the
 * two things a person decides about one student's money:
 *
 *   - student_fines.reference_name        who recommended the fine
 *   - student_fines.waive_reference_name  who recommended waiving it (a fine can be imposed on one person's
 *                                         word and waived on another's, so the two are kept apart)
 *   - student_fines.waived_by             the user who waived it (imposed_by already records who imposed it)
 *   - fee_assignment_discount.reference_name  who recommended the discount / fee reduction (applied_by already
 *                                         records who applied it)
 *
 * Additive only; every column is nullable and guarded, so it can be re-run safely. No column is positioned
 * with ->after(): the waive_* columns of this table are added by a later-dated migration on a fresh install.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_fines', function (Blueprint $t) {
            if (! Schema::hasColumn('student_fines', 'reference_name')) {
                $t->string('reference_name', 150)->nullable();
            }
            if (! Schema::hasColumn('student_fines', 'waive_reference_name')) {
                $t->string('waive_reference_name', 150)->nullable();
            }
            if (! Schema::hasColumn('student_fines', 'waived_by')) {
                $t->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('fee_assignment_discount', function (Blueprint $t) {
            if (! Schema::hasColumn('fee_assignment_discount', 'reference_name')) {
                $t->string('reference_name', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_fines', function (Blueprint $t) {
            if (Schema::hasColumn('student_fines', 'waived_by')) {
                $t->dropConstrainedForeignId('waived_by');
            }
            foreach (['waive_reference_name', 'reference_name'] as $column) {
                if (Schema::hasColumn('student_fines', $column)) {
                    $t->dropColumn($column);
                }
            }
        });

        Schema::table('fee_assignment_discount', function (Blueprint $t) {
            if (Schema::hasColumn('fee_assignment_discount', 'reference_name')) {
                $t->dropColumn('reference_name');
            }
        });
    }
};
