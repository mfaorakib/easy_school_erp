<?php

use Illuminate\Support\Facades\Route;
use Modules\Asset\Http\Controllers\AssetCategoryController;
use Modules\Asset\Http\Controllers\AssetController;
use Modules\Asset\Http\Controllers\AssetLocationController;

Route::middleware('auth')->prefix('assets')->name('assets.')->group(function () {
    Route::resource('categories', AssetCategoryController::class)->except('show');
    Route::resource('locations', AssetLocationController::class)->except('show');

    Route::get('/', [AssetController::class, 'index'])->name('index');
    Route::get('create', [AssetController::class, 'create'])->name('create');
    Route::post('/', [AssetController::class, 'store'])->name('store');
    Route::get('{asset}', [AssetController::class, 'show'])->name('show');
    Route::get('{asset}/edit', [AssetController::class, 'edit'])->name('edit');
    Route::put('{asset}', [AssetController::class, 'update'])->name('update');
    Route::put('{asset}/dispose', [AssetController::class, 'dispose'])->name('dispose');
    Route::delete('{asset}', [AssetController::class, 'destroy'])->name('destroy');
});
