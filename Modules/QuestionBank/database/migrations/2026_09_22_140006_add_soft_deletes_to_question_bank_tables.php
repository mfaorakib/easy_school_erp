<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The printed-paper question bank had no soft deletes, while its sibling
 * (Online Exam's MCQ bank) has had them from the start.
 *
 * That difference matters here more than there: qb_paper_questions cascades
 * on delete, so removing one question silently rewrote every saved paper that
 * used it — including papers already printed and sat. With deleted_at the row
 * survives, the cascade never fires, and an old paper still lists what was
 * actually on it.
 */
return new class extends Migration
{
    private const TABLES = ['qb_questions', 'qb_question_options', 'qb_papers', 'qb_chapters'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropSoftDeletes();
                });
            }
        }
    }
};
