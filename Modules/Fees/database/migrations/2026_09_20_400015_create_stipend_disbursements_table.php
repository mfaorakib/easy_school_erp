<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One actual payment made against a stipend award — "who received how much,
 * when, by what method", which is exactly what a funder's report asks for.
 *
 * Kept as its own table rather than a `paid_at` column on the award because a
 * stipend is paid in instalments (commonly quarterly), and the school needs the
 * history, not just the latest state.
 *
 * Posts into Accounting as an EXPENSE through the same (source_module,
 * source_id) idempotent path FeePayment uses for income, so stipend money
 * appears in the school's books instead of silently bypassing them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stipend_disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stipend_award_id')->constrained('stipend_awards')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            // Which instalment this is ("Q1 2026", "January") — free text because
            // programmes label their cycles differently.
            $table->string('period', 40)->nullable();
            $table->string('method', 30)->default('cash');
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['stipend_award_id', 'paid_on']);
            $table->index('paid_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stipend_disbursements');
    }
};
