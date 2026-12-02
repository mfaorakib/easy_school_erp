<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B-4: the public application asked for an address and previous school but not the religion,
 * blood group and birth-registration number the walk-in admission form now collects. Carrying
 * them on the application means a confirmed application produces the same student record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('admission_applications', 'religion_id')) {
                $table->foreignId('religion_id')->nullable()->after('gender_id')->constrained('base_setups')->nullOnDelete();
            }
            if (! Schema::hasColumn('admission_applications', 'blood_group_id')) {
                $table->foreignId('blood_group_id')->nullable()->after('religion_id')->constrained('base_setups')->nullOnDelete();
            }
            if (! Schema::hasColumn('admission_applications', 'birth_registration_no')) {
                $table->string('birth_registration_no', 30)->nullable()->after('date_of_birth');
            }
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            foreach (['religion_id', 'blood_group_id'] as $fk) {
                if (Schema::hasColumn('admission_applications', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            if (Schema::hasColumn('admission_applications', 'birth_registration_no')) {
                $table->dropColumn('birth_registration_no');
            }
        });
    }
};
