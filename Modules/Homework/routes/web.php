<?php

use Illuminate\Support\Facades\Route;
use Modules\Homework\Http\Controllers\EvaluationController;
use Modules\Homework\Http\Controllers\HomeworkController;
use Modules\Homework\Http\Controllers\NotebookCheckController;
use Modules\Homework\Http\Controllers\NotebookReportController;
use Modules\Homework\Http\Controllers\OverviewController;

Route::middleware('auth')->prefix('homework')->name('homework.')->group(function () {
    Route::trashRoutes('homeworks', HomeworkController::class, 'homeworks');
    Route::resource('homeworks', HomeworkController::class)->parameters(['homeworks' => 'homework']);

    Route::get('evaluate', [EvaluationController::class, 'index'])->name('evaluate.index');
    Route::post('evaluate', [EvaluationController::class, 'store'])->name('evaluate.store');

    Route::get('overview', [OverviewController::class, 'index'])->name('overview.index');

    // Notebook (copy / khata) checks. The fixed paths come BEFORE the resource so `report` / `export`
    // are not read as a check id.
    Route::get('notebook/report', [NotebookReportController::class, 'index'])->name('notebook.report');
    Route::get('notebook/report/print', [NotebookReportController::class, 'print'])->name('notebook.report.print');
    Route::get('notebook/report/export/{format}', [NotebookReportController::class, 'export'])->name('notebook.report.export');
    Route::get('notebook/export/{format}', [NotebookCheckController::class, 'export'])->name('notebook.export');
    Route::trashRoutes('notebook', NotebookCheckController::class, 'notebook');
    Route::resource('notebook', NotebookCheckController::class)->parameters(['notebook' => 'check']);
});
