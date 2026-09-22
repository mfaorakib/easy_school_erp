<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a subject assignment be restricted to one stream (Science/Commerce/
 * Arts) within a class+section — e.g. Class 9-A's Physics only applies to
 * its Science-group students, not every student in that section. Null means
 * "applies to everyone in the class+section", so existing assignments (and
 * any class that doesn't stream its students) keep working unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subject_assignments', function (Blueprint $table) {
            $table->foreignId('student_group_id')->nullable()->after('subject_id')
                ->constrained('student_groups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subject_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_group_id');
        });
    }
};
