<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single-row design configuration for printed question papers (school name
 * and per-paper content are always live data — only look-and-feel is stored here).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_paper_templates', function (Blueprint $table) {
            $table->id();
            $table->string('logo_path')->nullable();
            $table->string('accent_color', 7)->default('#4f46e5');
            $table->enum('font_family', ['sans', 'serif', 'bangla'])->default('bangla');
            $table->unsignedTinyInteger('columns')->default(1);
            $table->string('footer_note')->nullable();
            $table->boolean('show_watermark')->default(false);
            $table->string('watermark_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_paper_templates');
    }
};
