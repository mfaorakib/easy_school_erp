<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person's pinned menu pages ("favourites").
 *
 * Stored per user in the database - not in the browser - so a page pinned on the phone is pinned on the desktop
 * too. `pin_key` is "<group>:<link slug>" (e.g. "fees:fee_collect"), the same stable identity the menu uses, so a
 * pin survives a rename or a change of language. It is a preference, not user-data records: no soft delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('menu_pins')) {
            return;
        }

        Schema::create('menu_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('pin_key', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'pin_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_pins');
    }
};
