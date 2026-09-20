<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_papers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->unsignedSmallInteger('total_marks')->default(0);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('instructions')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('qb_paper_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qb_paper_id')->constrained('qb_papers')->cascadeOnDelete();
            $table->foreignId('qb_question_id')->constrained('qb_questions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedTinyInteger('marks_override')->nullable();
            $table->timestamps();

            $table->unique(['qb_paper_id', 'qb_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_paper_questions');
        Schema::dropIfExists('qb_papers');
    }
};
