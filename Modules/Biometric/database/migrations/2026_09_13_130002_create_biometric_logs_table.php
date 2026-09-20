<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Raw punch history pulled from a device — the audit trail and the
 * duplicate-import guard (the unique index below means re-syncing the same
 * device is always safe to re-run). `enrollable_*` is filled in lazily once
 * an admin maps that device_user_id, so an unmapped punch still gets
 * recorded and can be resolved retroactively instead of being dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_user_id');
            $table->dateTime('punch_time');
            $table->unsignedTinyInteger('verify_mode')->nullable();
            $table->unsignedTinyInteger('punch_type')->nullable();
            $table->nullableMorphs('enrollable');
            $table->timestamp('attendance_written_at')->nullable();
            $table->timestamps();

            $table->unique(['biometric_device_id', 'device_user_id', 'punch_time'], 'biometric_logs_dedupe_unique');
            $table->index(['enrollable_type', 'enrollable_id', 'punch_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_logs');
    }
};
