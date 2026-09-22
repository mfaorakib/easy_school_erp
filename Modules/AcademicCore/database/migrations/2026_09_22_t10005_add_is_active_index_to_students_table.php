<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * students.is_active is the most-filtered column in the app — the student
 * list, the CSV export, fee collection, the contact picker and the behaviour
 * screens all narrow by it — but it carried no index, so each of those was a
 * full table scan. Only admission_no was indexed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
        });
    }
};
