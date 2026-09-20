<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A deliberately lightweight, LOCAL license gate — this school's own
 * database holds the flag, toggled only via `php artisan license:activate`
 * / `license:deactivate` (never exposed in any Settings/admin screen). Every
 * check goes through LicenseService::isActive(), so if this ever needs to
 * become a real remote license-server check (once there's more than one
 * paying school), only that one class changes — nothing else in this
 * module has to know or care where the flag actually lives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_licenses', function (Blueprint $table) {
            $table->id();
            $table->string('feature_key')->unique();
            $table->boolean('is_active')->default(false);
            $table->date('expires_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_licenses');
    }
};
