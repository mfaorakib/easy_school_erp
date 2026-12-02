<?php

use Illuminate\Support\Facades\Route;
use Modules\Behaviour\Http\Controllers\BehaviourTypeController;
use Modules\Behaviour\Http\Controllers\RecordController;
use Modules\Behaviour\Http\Controllers\ReportController;

Route::middleware('auth')->prefix('behaviour')->name('behaviour.')->group(function () {
    Route::trashRoutes('types', BehaviourTypeController::class, 'types');
    Route::resource('types', BehaviourTypeController::class)->parameters(['types' => 'type']);

    Route::trashRoutes('records', RecordController::class, 'records');
    Route::resource('records', RecordController::class)->parameters(['records' => 'record']);

    Route::get('report', [ReportController::class, 'index'])->name('report.index');
    Route::get('report/export/{format}', [ReportController::class, 'export'])->name('report.export');
});
