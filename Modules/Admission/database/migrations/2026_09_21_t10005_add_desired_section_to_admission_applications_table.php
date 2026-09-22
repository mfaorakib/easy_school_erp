<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The applicant may optionally name a preferred section at apply time, but
 * placement is never final until staff confirm it (AdmissionReviewController
 * still requires section_id on confirm) — this column is just a hint carried
 * over to pre-select that field.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->foreignId('desired_section_id')->nullable()->after('desired_class_id')
                ->constrained('sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('desired_section_id');
        });
    }
};
