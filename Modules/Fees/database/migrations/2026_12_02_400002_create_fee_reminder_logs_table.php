<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row each time a student's family was reminded about fees.
 *
 * It is what stops a reminder becoming nagging: the rule "not again within N days" needs to know when the
 * last one went out, and the reminders screen shows it. A log is history, so no soft delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fee_reminder_logs')) {
            return;
        }

        Schema::create('fee_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('amount', 12, 2)->default(0);          // what the reminder said was owed
            $table->unsignedSmallInteger('fee_count')->default(0);
            $table->boolean('overdue')->default(false);
            $table->unsignedSmallInteger('recipients')->default(0); // logins notified (student and/or guardian)
            $table->unsignedSmallInteger('push_ready')->default(0); // of those, how many have a device subscribed
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['student_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_reminder_logs');
    }
};
