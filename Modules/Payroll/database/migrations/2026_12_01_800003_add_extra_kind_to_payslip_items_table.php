<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the payslip lines that came from extra-duty pay ("Exam duty × 3"), so they can be taken off
 * and rebuilt when the payslip is deleted, restored or has an extra payment added later. Null on every
 * ordinary salary line.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payslip_items') && ! Schema::hasColumn('payslip_items', 'extra_kind')) {
            Schema::table('payslip_items', function (Blueprint $table) {
                $table->string('extra_kind', 20)->nullable()->after('amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payslip_items', 'extra_kind')) {
            Schema::table('payslip_items', function (Blueprint $table) {
                $table->dropColumn('extra_kind');
            });
        }
    }
};
