<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proxy (substitute) classes: a teacher took another teacher's class for one period on one date.
 *
 * The class / section / period / subject are copied off the timetable slot instead of being read
 * through `timetable_entry_id`, so the history survives a later timetable edit (the slot can be
 * re-assigned or cleared and the proxy still says what was covered).
 *
 * `active_slot` is what makes "one live proxy per slot per date" a database rule: the model fills
 * it ("class-section-period-date") while the proxy is live and clears it when the proxy is
 * cancelled or trashed. NULLs never collide in a unique index, so any number of cancelled/trashed
 * rows can sit beside the one that counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('proxy_classes')) {
            return;
        }

        Schema::create('proxy_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('timetable_entry_id')->nullable()->constrained('timetable_entries')->nullOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('class_period_id')->constrained('class_periods')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('absent_teacher_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('substitute_teacher_id')->constrained('staff')->cascadeOnDelete();
            $table->string('reason', 20)->default('other'); // leave | absent | training | official_duty | other
            $table->string('notes', 500)->nullable();
            $table->string('status', 12)->default('assigned'); // assigned | taken | cancelled
            $table->timestamp('taken_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('active_slot', 60)->nullable()->unique('proxy_active_slot_unique');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['date', 'class_period_id'], 'proxy_date_period_idx');
            $table->index(['substitute_teacher_id', 'date'], 'proxy_substitute_date_idx');
            $table->index(['absent_teacher_id', 'date'], 'proxy_absent_date_idx');
            $table->index(['academic_year_id', 'date'], 'proxy_year_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proxy_classes');
    }
};
