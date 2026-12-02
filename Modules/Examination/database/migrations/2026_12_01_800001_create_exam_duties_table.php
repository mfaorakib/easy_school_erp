<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who watches which exam room: the invigilation / guard-duty roster of an exam.
 *
 * One row = one person on one duty (a room or a gate/hall post) for one sitting. Attending it is what
 * later earns the teacher an honorarium (Payroll → Extra duties), so the status is recorded here.
 * Year-scoped, soft-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exam_duties')) {
            return;
        }

        Schema::create('exam_duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->date('duty_date');
            $table->string('shift', 60)->nullable();
            $table->time('start_time');
            $table->time('end_time');
            // Null = a post that is not a room (gate, corridor, hall).
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('teacher_id')->constrained('staff')->cascadeOnDelete();
            $table->string('role', 30)->default('invigilator'); // invigilator | chief_invigilator | hall_supervisor | other
            $table->string('notes', 500)->nullable();
            $table->string('status', 15)->default('assigned');   // assigned | attended | absent | cancelled
            $table->timestamp('attended_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['exam_id', 'duty_date']);
            $table->index(['teacher_id', 'duty_date']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_duties');
    }
};
