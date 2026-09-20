<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One student's entitlement under one stipend programme for one academic year
 * ("Rifat is on the government stipend for 2026").
 *
 * Year-scoped and unique per (programme, student, year), so re-running an
 * enrolment import cannot silently award the same stipend twice — the same
 * guard `fee_assignments` uses for (master, student).
 *
 * The award is the entitlement; the money actually handed over lives in
 * `stipend_disbursements`, because a stipend is normally paid in instalments
 * and a report has to show which ones have and have not been paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stipend_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stipend_program_id')->constrained('stipend_programs')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            // What this particular student is entitled to per instalment; falls
            // back to the programme default when left null.
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('awarded_on')->nullable();
            // Government stipends are commonly paid into a mobile wallet or bank
            // account in the guardian's name — recorded here because the funder
            // asks for it in the disbursement report.
            $table->string('payee_name')->nullable();
            $table->string('payee_account', 60)->nullable();
            $table->string('payee_method', 30)->nullable();
            $table->string('status', 20)->default('active'); // active | suspended | ended
            $table->text('note')->nullable();
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['stipend_program_id', 'student_id', 'academic_year_id'], 'stipend_award_unique');
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stipend_awards');
    }
};
