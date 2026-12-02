<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money a staff member earns on top of their salary: exam guard duty, a proxy class, checking notebooks,
 * an extra class, overtime, a bonus. A row is either paid on its own ("pay now") or rolled into the
 * payslip of its month (pending -> in_payslip -> paid).
 *
 * A row that came from a duty / proxy class / notebook check keeps (source_type, source_id), which is
 * UNIQUE: the same source can never be paid twice, however often it is saved. Soft-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_extra_payments')) {
            return;
        }

        Schema::create('staff_extra_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->date('pay_date');
            $table->string('kind', 20); // exam_duty | proxy_class | notebook_check | extra_class | overtime | bonus | other
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('rate', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);       // quantity * rate unless overridden
            $table->boolean('amount_overridden')->default(false);
            $table->string('override_reason', 255)->nullable();
            $table->string('source_type', 150)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 15)->default('pending');    // pending | in_payslip | paid | cancelled
            $table->foreignId('payslip_id')->nullable()->constrained('payslips')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('method', 30)->nullable();
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            // Set when the source (a duty ...) was cancelled or deleted AFTER the money was paid: needs a human.
            $table->string('flag_note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source_type', 'source_id'], 'extra_pay_source_unique');
            $table->index(['staff_id', 'status', 'pay_date']);
            $table->index(['kind', 'pay_date']);
            $table->index('payslip_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_extra_payments');
    }
};
