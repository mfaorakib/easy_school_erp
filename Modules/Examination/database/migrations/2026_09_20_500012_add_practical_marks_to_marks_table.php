<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The practical half of a student's marks for one subject.
 *
 * It lives alongside marks_obtained rather than as a second `marks` row so the
 * existing unique key (exam, student, subject) still holds -- a second row per
 * subject would break every count, average and tabulation that assumes one.
 * marks_obtained keeps its meaning (the theory paper); the subject total is the
 * two added together, which ExamResultService now does.
 *
 * Nullable, not 0: "no practical in this subject" and "sat the practical and
 * scored nothing" are different facts, and a default of 0 would silently drag
 * down every existing result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marks', function (Blueprint $table) {
            $table->decimal('practical_marks', 6, 2)->nullable()->after('marks_obtained');
        });
    }

    public function down(): void
    {
        Schema::table('marks', function (Blueprint $table) {
            $table->dropColumn('practical_marks');
        });
    }
};
