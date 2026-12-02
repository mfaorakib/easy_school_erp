<?php

use Illuminate\Support\Facades\Route;
use Modules\Communication\Http\Controllers\BroadcastController;
use Modules\Communication\Http\Controllers\EventController;
use Modules\Communication\Http\Controllers\MessageTemplateController;
use Modules\Communication\Http\Controllers\NoticeBoardController;
use Modules\Communication\Http\Controllers\NoticeController;

Route::middleware('auth')->prefix('communication')->name('communication.')->group(function () {
    Route::get('board', [NoticeBoardController::class, 'index'])->name('board.index');

    Route::trashRoutes('notices', NoticeController::class, 'notices');
    Route::resource('notices', NoticeController::class)->parameters(['notices' => 'notice']);

    Route::trashRoutes('events', EventController::class, 'events');
    Route::resource('events', EventController::class)->parameters(['events' => 'event']);

    // "Send message": push + bell messages to guardians / students / staff (free; no SMS gateway).
    Route::get('send', [BroadcastController::class, 'create'])->name('broadcasts.create');
    Route::post('send/preview', [BroadcastController::class, 'preview'])->name('broadcasts.preview');
    Route::post('send', [BroadcastController::class, 'store'])->name('broadcasts.store');
    Route::get('messages', [BroadcastController::class, 'index'])->name('broadcasts.index');
    Route::get('messages/{broadcast}', [BroadcastController::class, 'show'])->name('broadcasts.show');

    // Reusable wording. `samples` is registered before the resource so it is not read as a template id.
    Route::post('templates/samples', [MessageTemplateController::class, 'samples'])->name('templates.samples');
    Route::trashRoutes('templates', MessageTemplateController::class, 'templates');
    Route::resource('templates', MessageTemplateController::class)->parameters(['templates' => 'template']);
});
