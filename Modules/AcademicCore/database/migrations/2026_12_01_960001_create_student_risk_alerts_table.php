<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which CRITICAL early-warning flag of which student a class teacher has already been
 * told about, so `students:risk-scan` can run every day and still notify only once per episode.
 *
 * One row per (student, flag code). `cleared_at` is set when the flag stops being critical; if it
 * becomes critical again later that is a new episode (the row is re-opened and notified again).
 * It is a bookkeeping log, not user data: no soft delete, and it goes with the student.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_risk_alerts')) {
            return;
        }

        Schema::create('student_risk_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('severity', 10)->default('critical');
            $table->date('since')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'code'], 'student_risk_alert_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_risk_alerts');
    }
};
