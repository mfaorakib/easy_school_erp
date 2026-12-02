<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Printed serial numbers for certificates and letters (CERT-2026-000123).
 *
 * `document_issuances` could not carry them: it holds ONE row per (template,
 * holder) - the permanent official number of a TC or an experience letter - so a
 * second merit certificate for the same pupil, or a general (no-holder)
 * certificate, has nowhere to go. A serial is per ISSUED paper instead: one row
 * per (generation, holder), so a replay of that generation finds the same row and
 * re-prints the same number, while a fresh "generate" is a new issue and gets the
 * next number.
 *
 * `document_serial_counters` is the race-safe sequence: one row per year, locked
 * (SELECT ... FOR UPDATE) while a batch reserves its block of numbers, so two
 * clerks generating at once can never be handed the same serial. The unique
 * (year, seq) and serial_no keys are the backstop.
 *
 * Deliberately no foreign keys to templates: forever-deleting a template must not
 * erase the register of serials that were already handed out.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_serial_counters')) {
            Schema::create('document_serial_counters', function (Blueprint $table) {
                $table->unsignedSmallInteger('serial_year')->primary();
                $table->unsignedInteger('last_seq')->default(0);
            });
        }

        if (! Schema::hasTable('document_serials')) {
            Schema::create('document_serials', function (Blueprint $table) {
                $table->id();
                $table->string('serial_no', 40)->unique();
                $table->unsignedSmallInteger('serial_year');
                $table->unsignedInteger('serial_seq');
                $table->unsignedBigInteger('generation_log_id');
                $table->unsignedBigInteger('certificate_template_id');
                $table->string('holder_type', 20);
                $table->unsignedBigInteger('holder_id')->default(0); // 0 = a general (no-holder) certificate
                $table->timestamps();

                $table->unique(['serial_year', 'serial_seq'], 'doc_serial_seq_unique');
                $table->unique(['generation_log_id', 'holder_id'], 'doc_serial_log_holder_unique');
                $table->index(['certificate_template_id', 'holder_type', 'holder_id'], 'doc_serial_holder_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_serials');
        Schema::dropIfExists('document_serial_counters');
    }
};
