<?php

use Illuminate\Support\Facades\Route;
use Modules\Admission\Http\Controllers\AdminApplicationController;
use Modules\Admission\Http\Controllers\AdmissionReviewController;
use Modules\Admission\Http\Controllers\AdmissionSettingController;
use Modules\Admission\Http\Controllers\PublicApplyController;
use Modules\Admission\Http\Controllers\PublicStatusController;

/*
 * Public admission form (no auth).
 */
Route::prefix('admission')->name('admission.')->group(function () {
    // Apply (Agent A)
    Route::get('apply', [PublicApplyController::class, 'create'])->name('apply');
    // Unauthenticated form — throttled so a script can't flood applications.
    Route::post('apply', [PublicApplyController::class, 'store'])->middleware('throttle:5,1')->name('apply.store');
    Route::get('applied/{application:reference_no}', [PublicApplyController::class, 'applied'])->name('applied');

    // Status check (Agent B)
    Route::get('status', [PublicStatusController::class, 'show'])->name('status');
    Route::post('status', [PublicStatusController::class, 'lookup'])->middleware('throttle:20,1')->name('status.lookup');
});

/*
 * Admin review + settings (auth).
 */
Route::middleware('auth')->prefix('admission-admin')->name('admission.admin.')->group(function () {
    // Applications list + detail (Agent C)
    Route::get('applications', [AdminApplicationController::class, 'index'])->name('applications.index');
    // Trash actions first so "bulk" is never read as an application id.
    Route::trashRoutes('applications', AdminApplicationController::class, 'applications');
    Route::get('applications/{application}', [AdminApplicationController::class, 'show'])->name('applications.show');
    Route::get('applications/{application}/edit', [AdminApplicationController::class, 'edit'])->name('applications.edit');
    Route::put('applications/{application}', [AdminApplicationController::class, 'update'])->name('applications.update');
    Route::delete('applications/{application}', [AdminApplicationController::class, 'destroy'])->name('applications.destroy');
    Route::get('applications/{application}/print', [AdminApplicationController::class, 'print'])->name('applications.print');
    Route::get('applications/{application}/documents/{document}/file', [AdminApplicationController::class, 'file'])->name('applications.documents.file');

    // Confirm / reject actions (Agent D) — posted from Agent C's show page
    Route::post('applications/{application}/confirm', [AdmissionReviewController::class, 'confirm'])->name('applications.confirm');
    Route::post('applications/{application}/reject', [AdmissionReviewController::class, 'reject'])->name('applications.reject');

    // ID-format settings (Agent E)
    Route::get('settings', [AdmissionSettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [AdmissionSettingController::class, 'update'])->name('settings.update');
});
