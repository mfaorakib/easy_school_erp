<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * student_attendances is the largest table in the system (students × school
 * days), yet `date` was never the leading column of any index: the composite
 * leads with class_id and the daily-unique index leads with student_id. A
 * date-range read with no class filter — the attendance report and the
 * dashboard trend both do exactly that — could use neither, and scanned the
 * whole table. staff_attendances already has this index; this brings the
 * bigger sibling in line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->dropIndex(['date']);
        });
    }
};
