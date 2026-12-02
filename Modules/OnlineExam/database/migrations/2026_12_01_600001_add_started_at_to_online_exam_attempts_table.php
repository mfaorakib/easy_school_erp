<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The server has to know WHEN a student started an exam: the duration is
 * counted from that moment (QA item O-1), and a student who closes the tab can
 * come back and resume with the clock still running (O-2).
 *
 * Attempts created before this column existed fall back to created_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('online_exam_attempts') && ! Schema::hasColumn('online_exam_attempts', 'started_at')) {
            Schema::table('online_exam_attempts', function (Blueprint $table) {
                $table->timestamp('started_at')->nullable()->after('total_marks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('online_exam_attempts') && Schema::hasColumn('online_exam_attempts', 'started_at')) {
            Schema::table('online_exam_attempts', function (Blueprint $table) {
                $table->dropColumn('started_at');
            });
        }
    }
};
