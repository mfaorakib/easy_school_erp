<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Which class's notebooks (khata) did which teacher check, and when."
 *
 * One header row per check: a teacher looked through the copies of one class + section
 * for one subject on one day. Whether the teacher also ticked off every student
 * (notebook_check_students) or only typed "I checked 28 of 40" is the teacher's choice,
 * so the header carries the totals itself and the per-student rows are optional detail.
 *
 * class / section / subject use RESTRICT, not CASCADE: this is a log of work that was done,
 * so deleting a class for good must be refused ("still in use") rather than silently take
 * every notebook check of that class with it. The teacher is nulled if their staff row goes.
 * Year-scoped like homeworks (academic_year_id), soft-deleted like every user-data table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notebook_checks')) {
            return;
        }

        Schema::create('notebook_checks', function (Blueprint $table) {
            $table->id();
            $table->date('check_date');
            $table->foreignId('teacher_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            // classwork | homework | exercise | lab | other (Modules\Homework\Enums\NotebookKind)
            $table->string('kind', 20)->default('classwork');
            // Section size when the check was recorded, so a later promotion does not rewrite history.
            $table->unsignedInteger('total_students')->default(0);
            $table->unsignedInteger('checked_count')->default(0);
            $table->string('remarks', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['teacher_id', 'check_date']);
            $table->index(['class_id', 'section_id', 'subject_id', 'check_date'], 'notebook_checks_target_date_index');
            $table->index(['academic_year_id', 'check_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notebook_checks');
    }
};
