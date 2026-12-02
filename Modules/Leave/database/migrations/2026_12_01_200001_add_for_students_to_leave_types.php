<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leave types are shared by staff and students (the student portal lists them),
 * so a student could pick "Maternity Leave" or "Earned Leave" (QA SL-1). Each type
 * now says whether students may use it. Existing types stay available to students
 * except the ones that can only mean staff leave.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_types') || Schema::hasColumn('leave_types', 'for_students')) {
            return;
        }

        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('for_students')->default(true)->after('is_active');
        });

        DB::table('leave_types')
            ->where(fn ($q) => $q->where('name', 'like', '%maternity%')
                ->orWhere('name', 'like', '%paternity%')
                ->orWhere('name', 'like', '%earned%'))
            ->update(['for_students' => false]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('leave_types', 'for_students')) {
            Schema::table('leave_types', function (Blueprint $table) {
                $table->dropColumn('for_students');
            });
        }
    }
};
