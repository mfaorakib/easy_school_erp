<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The exam date is set by whoever creates the paper (a teacher/question
 * setter) — it varies per paper and can't be inferred, unlike the school
 * name (which comes from Builder's SiteSetting and needs no per-paper
 * input). Nullable: older papers created before this column existed, and a
 * paper drafted before a date is fixed, both leave it blank.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qb_papers', function (Blueprint $table) {
            $table->date('exam_date')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('qb_papers', function (Blueprint $table) {
            $table->dropColumn('exam_date');
        });
    }
};
