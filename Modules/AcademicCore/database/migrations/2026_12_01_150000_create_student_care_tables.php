<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student care: health, emergency contacts and authorised pickup, parent meetings and
 * counselling notes, clubs / sports / awards.
 *
 * Every table belongs to ONE student (ON DELETE CASCADE, like the student's other child
 * tables - and a student that still has care records can no longer be deleted for good,
 * see ReferenceGuard), is soft-deleted, and is activity-logged by its model. The
 * year-bound ones (visits, meetings, activities) carry academic_year_id for reporting
 * but stay visible in every year, like the student's own profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_health_profiles')) {
            Schema::create('student_health_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
                $table->string('blood_group', 5)->nullable();
                $table->text('allergies')->nullable();
                $table->text('chronic_conditions')->nullable();
                $table->text('current_medications')->nullable();
                $table->text('disabilities')->nullable();
                $table->string('doctor_name', 120)->nullable();
                $table->string('doctor_phone', 20)->nullable();
                $table->string('insurance_provider', 120)->nullable();
                $table->string('insurance_policy_no', 60)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('student_vaccinations')) {
            Schema::create('student_vaccinations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->string('vaccine', 120);
                $table->unsignedTinyInteger('dose_no')->nullable();
                $table->date('given_on');
                $table->date('next_due_on')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'given_on']);
            });
        }

        if (! Schema::hasTable('student_measurements')) {
            Schema::create('student_measurements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->date('measured_on');
                $table->decimal('height_cm', 5, 1)->nullable();
                $table->decimal('weight_kg', 5, 1)->nullable();
                $table->decimal('bmi', 4, 1)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'measured_on']);
            });
        }

        if (! Schema::hasTable('student_health_visits')) {
            Schema::create('student_health_visits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->unsignedBigInteger('academic_year_id')->nullable()->index();
                $table->date('visited_on');
                $table->time('visit_time')->nullable();
                $table->string('complaint', 255);
                $table->text('action_taken')->nullable();
                $table->boolean('sent_home')->default(false);
                $table->boolean('guardian_informed')->default(false);
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'visited_on']);
            });
        }

        if (! Schema::hasTable('student_contacts')) {
            Schema::create('student_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('relation', 60);
                $table->string('phone', 20);
                $table->string('alt_phone', 20)->nullable();
                $table->string('address', 255)->nullable();
                $table->boolean('is_emergency')->default(true);
                $table->boolean('can_pickup')->default(false);
                $table->unsignedTinyInteger('priority')->default(1);
                $table->string('id_no', 40)->nullable();
                $table->string('photo', 255)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'priority']);
                $table->index('phone');
            });
        }

        if (! Schema::hasTable('student_pickup_logs')) {
            Schema::create('student_pickup_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                // No FK: a contact that is later force-deleted must not erase the history of who collected the child.
                $table->unsignedBigInteger('student_contact_id')->nullable()->index();
                $table->string('picked_up_by', 120);
                $table->boolean('was_authorised')->default(false);
                $table->dateTime('picked_up_at');
                $table->string('reason', 255)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'picked_up_at']);
            });
        }

        if (! Schema::hasTable('student_meetings')) {
            Schema::create('student_meetings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->unsignedBigInteger('academic_year_id')->nullable()->index();
                $table->date('meeting_on');
                $table->string('kind', 30);
                $table->string('attendees', 255)->nullable();
                $table->text('summary');
                $table->text('action_items')->nullable();
                $table->date('follow_up_on')->nullable();
                $table->boolean('follow_up_done')->default(false);
                $table->timestamp('follow_up_notified_at')->nullable();
                $table->boolean('is_confidential')->default(false);
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'meeting_on']);
                $table->index(['follow_up_on', 'follow_up_done']);
            });
        }

        if (! Schema::hasTable('student_activities')) {
            Schema::create('student_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->unsignedBigInteger('academic_year_id')->nullable()->index();
                $table->string('kind', 20);
                $table->string('title', 150);
                $table->string('level', 20)->nullable();
                $table->string('position', 100)->nullable();
                $table->date('activity_date');
                $table->date('end_date')->nullable();
                $table->string('organiser', 150)->nullable();
                $table->text('notes')->nullable();
                // The Documents generation log of the certificate issued for this award (no FK: Documents is a separate module).
                $table->unsignedBigInteger('certificate_log_id')->nullable()->index();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['student_id', 'activity_date']);
                $table->index('kind');
            });
        }
    }

    public function down(): void
    {
        foreach (['student_activities', 'student_meetings', 'student_pickup_logs', 'student_contacts', 'student_health_visits', 'student_measurements', 'student_vaccinations', 'student_health_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
