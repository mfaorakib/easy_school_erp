<?php

use Illuminate\Support\Facades\Route;
use Modules\QuestionBank\Http\Controllers\QbChapterController;
use Modules\QuestionBank\Http\Controllers\QbPaperController;
use Modules\QuestionBank\Http\Controllers\QbPaperTemplateController;
use Modules\QuestionBank\Http\Controllers\QbPdfUploadController;
use Modules\QuestionBank\Http\Controllers\QbQuestionController;
use Modules\QuestionBank\Http\Controllers\QbSettingController;

Route::middleware(['auth', 'license:question_bank'])->prefix('question-bank')->name('qb.')->group(function () {
    Route::resource('chapters', QbChapterController::class)->except('show');
    Route::resource('questions', QbQuestionController::class)->except('show');
    Route::post('questions/{question}/approve', [QbQuestionController::class, 'approve'])->name('questions.approve');

    Route::resource('uploads', QbPdfUploadController::class)->only(['index', 'create', 'store', 'show', 'destroy']);

    Route::resource('papers', QbPaperController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
    Route::get('papers/{paper}/pdf', [QbPaperController::class, 'pdf'])->name('papers.pdf');

    // Paper look-and-feel: logo, accent color, font, columns, watermark, footer note.
    Route::get('paper-template', [QbPaperTemplateController::class, 'edit'])->name('paperTemplate.edit');
    Route::put('paper-template', [QbPaperTemplateController::class, 'update'])->name('paperTemplate.update');
    Route::match(['post', 'put'], 'paper-template/preview', [QbPaperTemplateController::class, 'preview'])->name('paperTemplate.preview');

    Route::get('settings', [QbSettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [QbSettingController::class, 'update'])->name('settings.update');
});
