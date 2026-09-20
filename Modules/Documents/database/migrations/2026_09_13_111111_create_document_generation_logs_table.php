<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per generate action (ID card batch or certificate batch), so a
 * previously generated document can be pulled up again from a history list
 * instead of only existing for as long as the print tab stays open. Distinct
 * from document_issuances, which tracks a numbered document's PERMANENT
 * number per (template, holder) — this table is an append-only log of every
 * time someone actually pressed "generate", including reprints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_generation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 20); // 'id_card' | 'certificate'
            $table->unsignedBigInteger('template_id');
            $table->string('holder_type', 20); // 'student' | 'staff' | 'general'
            $table->json('holder_ids'); // empty array for a general (no-holder) certificate
            $table->unsignedInteger('holder_count')->default(0);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['document_type', 'template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_generation_logs');
    }
};
