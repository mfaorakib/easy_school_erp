<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maps a device's own numeric/PIN user id to a Student or Staff row.
 * Polymorphic (not two separate staff/student tables) because the same
 * physical device can enroll both, and the sync service resolves a punch's
 * owner without caring which kind of person it turned out to be.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')->constrained()->cascadeOnDelete();
            $table->string('device_user_id');
            $table->morphs('enrollable');
            $table->timestamps();

            $table->unique(['biometric_device_id', 'device_user_id']);
            $table->unique(['biometric_device_id', 'enrollable_type', 'enrollable_id'], 'biometric_enrollments_device_person_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_enrollments');
    }
};
