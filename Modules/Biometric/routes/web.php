<?php

use Illuminate\Support\Facades\Route;
use Modules\Biometric\Http\Controllers\BiometricDeviceController;
use Modules\Biometric\Http\Controllers\BiometricEnrollmentController;
use Modules\Biometric\Http\Controllers\BiometricLogController;
use Modules\Biometric\Http\Controllers\BiometricSettingController;

// 'license:biometric' -- this module is sold separately, so a school that
// has not bought it gets a 403 here as well as a hidden menu. Hiding the
// menu alone would leave every URL open to anyone who typed one.
Route::middleware(['auth', 'license:biometric'])->prefix('biometric')->name('biometric.')->group(function () {
    Route::trashRoutes('devices', BiometricDeviceController::class, 'devices');
    Route::resource('devices', BiometricDeviceController::class);
    Route::post('devices/{device}/test', [BiometricDeviceController::class, 'testConnection'])->name('devices.test');
    Route::post('devices/{device}/sync', [BiometricDeviceController::class, 'syncNow'])->name('devices.sync');

    Route::trashRoutes('enrollments', BiometricEnrollmentController::class, 'enrollments');
    Route::resource('enrollments', BiometricEnrollmentController::class)->parameters(['enrollments' => 'enrollment']);

    // Punch logs are an audit trail: list + view only.
    Route::get('logs', [BiometricLogController::class, 'index'])->name('logs.index');
    Route::get('logs/{log}', [BiometricLogController::class, 'show'])->name('logs.show');

    Route::get('settings', [BiometricSettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [BiometricSettingController::class, 'update'])->name('settings.update');
});
