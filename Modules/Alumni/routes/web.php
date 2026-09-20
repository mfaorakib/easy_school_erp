<?php

use Illuminate\Support\Facades\Route;
use Modules\Alumni\Http\Controllers\AlumniController;

Route::middleware('auth')->prefix('alumni')->name('alumni.')->group(function () {
    Route::get('/', [AlumniController::class, 'index'])->name('index');
    Route::get('create', [AlumniController::class, 'create'])->name('create');
    Route::post('/', [AlumniController::class, 'store'])->name('store');
    Route::get('{alumnus}', [AlumniController::class, 'show'])->name('show');
    Route::get('{alumnus}/edit', [AlumniController::class, 'edit'])->name('edit');
    Route::put('{alumnus}', [AlumniController::class, 'update'])->name('update');
    Route::delete('{alumnus}', [AlumniController::class, 'destroy'])->name('destroy');
});
