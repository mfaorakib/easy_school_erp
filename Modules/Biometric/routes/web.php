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
    Route::resource('devices', BiometricDeviceController::class)->except('show');
    Route::post('devices/{device}/test', [BiometricDeviceController::class, 'testConnection'])->name('devices.test');
    Route::post('devices/{device}/sync', [BiometricDeviceController::class, 'syncNow'])->name('devices.sync');

    Route::get('enrollments', [BiometricEnrollmentController::class, 'index'])->name('enrollments.index');
    Route::get('enrollments/create', [BiometricEnrollmentController::class, 'create'])->name('enrollments.create');
    Route::post('enrollments', [BiometricEnrollmentController::class, 'store'])->name('enrollments.store');
    Route::delete('enrollments/{enrollment}', [BiometricEnrollmentController::class, 'destroy'])->name('enrollments.destroy');

    Route::get('logs', [BiometricLogController::class, 'index'])->name('logs.index');

    Route::get('settings', [BiometricSettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [BiometricSettingController::class, 'update'])->name('settings.update');
});
