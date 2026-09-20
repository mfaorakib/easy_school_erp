<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Only used for type=mcq — true_false/theory keep their answer in qb_questions.answer_text alone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qb_question_id')->constrained('qb_questions')->cascadeOnDelete();
            $table->string('option_text');
            $table->boolean('is_correct')->default(false);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_question_options');
    }
};
