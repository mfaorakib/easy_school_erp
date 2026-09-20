<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's registration for a public board examination (SSC, JSC/JDC, HSC,
 * Dakhil, ...).
 *
 * Kept separate from `students` because these numbers belong to one specific
 * exam sitting, not to the student for life: the same person has a JSC
 * registration and later an SSC one, each with its own roll, board, session and
 * group. Storing them as columns on `students` would make the second one
 * overwrite the first.
 *
 * `board_roll` is unique per (exam_type, exam_year) rather than globally — two
 * boards, or two years, legitimately reuse the same roll number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();

            // SSC | JSC | HSC | Dakhil | Vocational ... free-form because boards
            // add and rename sittings over time.
            $table->string('exam_type', 30);
            $table->year('exam_year');
            $table->string('board', 40)->nullable();

            $table->string('registration_no', 40)->nullable();
            $table->string('board_roll', 40)->nullable();
            // Science / Business Studies / Humanities — the board group, which is
            // not always the school's internal student_group.
            $table->string('group_name', 40)->nullable();
            $table->string('session', 20)->nullable();

            $table->string('centre_name', 150)->nullable();
            $table->string('centre_code', 20)->nullable();

            // pending | registered | appeared | passed | failed
            $table->string('status', 20)->default('pending');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // One registration per student per sitting.
            $table->unique(['student_id', 'exam_type', 'exam_year'], 'board_reg_student_sitting_unique');
            // A roll is unique WITHIN a sitting, not globally — two different
            // years (or boards) legitimately reuse the same roll number. NULLs
            // are exempt from a MySQL unique index, so rolls can be filled in
            // later as the board issues them.
            $table->unique(['exam_type', 'exam_year', 'board_roll'], 'board_reg_roll_unique');
            $table->index(['exam_type', 'exam_year']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_registrations');
    }
};
