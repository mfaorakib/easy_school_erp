<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Practical marks and the practical sitting's own date/time.
 *
 * A practical paper is usually sat on a different day from the theory paper and
 * carries its own share of the subject total (Physics: theory 75 + practical
 * 25). Those are separate facts from the theory row's exam_date/start_time, so
 * they get their own columns rather than a second schedule row -- one row per
 * (exam, class, section, subject) is what the unique key and every consumer
 * already assume, and splitting it would double-count subjects everywhere.
 *
 * All nullable: a subject without a practical leaves them empty, which is what
 * every existing row becomes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_schedules', function (Blueprint $table) {
            $table->decimal('practical_full_mark', 8, 2)->nullable()->after('pass_mark');
            $table->decimal('practical_pass_mark', 8, 2)->nullable()->after('practical_full_mark');
            $table->date('practical_date')->nullable()->after('practical_pass_mark');
            $table->time('practical_start_time')->nullable()->after('practical_date');
            $table->time('practical_end_time')->nullable()->after('practical_start_time');
        });
    }

    public function down(): void
    {
        Schema::table('exam_schedules', function (Blueprint $table) {
            $table->dropColumn([
                'practical_full_mark', 'practical_pass_mark',
                'practical_date', 'practical_start_time', 'practical_end_time',
            ]);
        });
    }
};
