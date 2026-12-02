<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Send message": push + in-app messages to guardians, students and staff, free of any SMS gateway.
 *
 * - message_templates: reusable wording (user data -> soft deletes, Trash view).
 * - broadcasts / broadcast_recipients: the log. One row per send, and one per person it was
 *   addressed to with the exact words they got and whether they had a device to push to. A log is
 *   history, so neither is soft-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_templates')) {
            Schema::create('message_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('category', 30)->default('general'); // general | fee | attendance | exam | notice
                $table->string('title', 120);
                $table->text('body');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('broadcasts')) {
            Schema::create('broadcasts', function (Blueprint $table) {
                $table->id();
                $table->string('title', 120);
                $table->text('body');
                $table->string('audience', 30);            // guardians | class | fee_due | absent | staff
                $table->json('audience_params')->nullable();
                $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('target_count')->default(0);    // students (or staff) it was aimed at
                $table->unsignedInteger('recipient_count')->default(0); // people with a login who were messaged
                $table->unsignedInteger('push_count')->default(0);      // of those, how many have a device subscribed
                $table->unsignedInteger('no_account_count')->default(0); // targets nobody could be reached for
                $table->timestamps();

                $table->index('created_at');
            });
        }

        if (! Schema::hasTable('broadcast_recipients')) {
            Schema::create('broadcast_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('broadcast_id')->constrained('broadcasts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('student_id')->nullable();
                $table->string('title', 120);
                $table->text('body');
                $table->boolean('has_push')->default(false);
                $table->timestamp('created_at')->nullable();

                $table->index(['broadcast_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('message_templates');
    }
};
