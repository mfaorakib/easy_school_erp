<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single-row design configuration for the fee payment receipt (school name
 * and amounts are always live data — only look-and-feel is stored here).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_receipt_templates', function (Blueprint $table) {
            $table->id();
            $table->string('logo_path')->nullable();
            $table->string('accent_color', 7)->default('#0f766e');
            $table->enum('font_family', ['sans', 'serif', 'elegant'])->default('sans');
            $table->string('footer_note')->nullable();
            $table->string('signature_label')->nullable();
            $table->boolean('show_signature_line')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_receipt_templates');
    }
};
