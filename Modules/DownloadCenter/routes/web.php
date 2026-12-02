<?php

use Illuminate\Support\Facades\Route;
use Modules\DownloadCenter\Http\Controllers\CenterController;
use Modules\DownloadCenter\Http\Controllers\ContentController;
use Modules\DownloadCenter\Http\Controllers\ContentTypeController;
use Modules\DownloadCenter\Http\Controllers\FileController;

Route::middleware('auth')->prefix('downloadcenter')->name('downloadcenter.')->group(function () {
    // The reader's list (staff, students, parents) and the authorised file stream behind every upload link.
    Route::get('center', [CenterController::class, 'index'])->name('center.index');
    Route::get('files/{content}', [FileController::class, 'show'])->name('files.show');

    Route::trashRoutes('contents', ContentController::class, 'contents');
    Route::resource('contents', ContentController::class)->parameters(['contents' => 'content']);

    Route::trashRoutes('types', ContentTypeController::class, 'types');
    Route::resource('types', ContentTypeController::class)->parameters(['types' => 'type']);
});
