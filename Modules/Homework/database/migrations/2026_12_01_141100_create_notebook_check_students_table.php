<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional per-student detail of a notebook check: what the teacher found in THIS student's
 * notebook (checked, not submitted, incomplete, absent), with an optional remark / mark / grade.
 * Read by the student profile ("how often were my notebooks checked, and what was found").
 *
 * Owned by its header (notebook_checks), so it is deleted with it and has no trash of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notebook_check_students')) {
            return;
        }

        Schema::create('notebook_check_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notebook_check_id')->constrained('notebook_checks')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            // checked | not_submitted | incomplete | absent (Modules\Homework\Models\NotebookCheckStudent::STATUSES)
            $table->string('status', 20)->default('checked');
            $table->string('remark', 255)->nullable();
            $table->decimal('marks', 6, 2)->nullable();
            $table->string('grade', 10)->nullable();
            $table->timestamps();

            $table->unique(['notebook_check_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notebook_check_students');
    }
};
