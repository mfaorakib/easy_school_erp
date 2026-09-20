<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `answer_text` is NOT NULL — every question, whether typed in by a teacher
 * or produced by AI, must be saved with its answer already attached
 * (correct MCQ option text for mcq/true_false, the model answer for
 * theory). There is no workflow that creates a question without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qb_chapter_id')->constrained('qb_chapters')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->enum('type', ['mcq', 'true_false', 'theory']);
            $table->text('question_text');
            $table->text('answer_text');
            $table->unsignedTinyInteger('marks')->default(1);
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->enum('source', ['manual', 'ai'])->default('manual');
            $table->boolean('is_approved')->default(true);
            $table->foreignId('qb_pdf_upload_id')->nullable()->constrained('qb_pdf_uploads')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['qb_chapter_id', 'type', 'is_approved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_questions');
    }
};
