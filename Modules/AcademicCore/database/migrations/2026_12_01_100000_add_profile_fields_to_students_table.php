<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B-4: the walk-in admission form had no birth-registration number or previous
 * school (the public application form already had the school). Stored on the
 * student so both entry points keep the same data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'birth_registration_no')) {
                $table->string('birth_registration_no', 30)->nullable()->after('national_id_no');
            }
            if (! Schema::hasColumn('students', 'previous_school')) {
                $table->string('previous_school', 150)->nullable()->after('birth_registration_no');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            foreach (['birth_registration_no', 'previous_school'] as $column) {
                if (Schema::hasColumn('students', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
