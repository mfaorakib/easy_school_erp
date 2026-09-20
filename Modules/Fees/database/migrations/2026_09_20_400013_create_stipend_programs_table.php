<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stipend/scholarship SCHEME the school disburses under — e.g. the government
 * "উপবৃত্তি" programme, a trust fund, or the school's own merit award.
 *
 * Deliberately separate from `fee_discounts`: a discount REDUCES what a student
 * owes, while a stipend is money actually PAID OUT to (or on behalf of) the
 * student. The two answer different questions — "why is this bill smaller?" vs
 * "who received how much, from which fund, and when?" — and a school has to
 * report the second one to whoever provided the money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stipend_programs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->nullable()->unique();
            // government | trust | school | other — who funds it, which is the
            // first thing any stipend report is grouped by.
            $table->string('source', 30)->default('government');
            $table->string('funder')->nullable();
            // The usual per-instalment amount; each award may still override it
            // (a stipend often varies by class or attendance).
            $table->decimal('default_amount', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stipend_programs');
    }
};
