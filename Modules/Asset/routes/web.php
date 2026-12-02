<?php

use Illuminate\Support\Facades\Route;
use Modules\Asset\Http\Controllers\AssetCategoryController;
use Modules\Asset\Http\Controllers\AssetController;
use Modules\Asset\Http\Controllers\AssetLocationController;

Route::middleware('auth')->prefix('assets')->name('assets.')->group(function () {
    Route::trashRoutes('categories', AssetCategoryController::class, 'categories');
    Route::resource('categories', AssetCategoryController::class);
    Route::trashRoutes('locations', AssetLocationController::class, 'locations');
    Route::resource('locations', AssetLocationController::class);

    // The assets themselves live at the module root (/assets, /assets/{asset}); the trash routes
    // are declared before `{asset}` so `bulk` is not read as an id.
    Route::post('bulk', [AssetController::class, 'bulk'])->name('bulk');
    Route::post('{id}/restore', [AssetController::class, 'restore'])->name('restore')->whereNumber('id');
    Route::delete('{id}/force', [AssetController::class, 'forceDestroy'])->name('force')->whereNumber('id');

    Route::get('/', [AssetController::class, 'index'])->name('index');
    Route::get('create', [AssetController::class, 'create'])->name('create');
    Route::post('/', [AssetController::class, 'store'])->name('store');
    Route::get('{asset}', [AssetController::class, 'show'])->name('show');
    Route::get('{asset}/edit', [AssetController::class, 'edit'])->name('edit');
    Route::put('{asset}', [AssetController::class, 'update'])->name('update');
    Route::put('{asset}/dispose', [AssetController::class, 'dispose'])->name('dispose');
    Route::delete('{asset}', [AssetController::class, 'destroy'])->name('destroy');
});
