<?php

use Illuminate\Support\Facades\Route;
use Modules\AcademicCore\Http\Controllers\StudentFamilyController;
use Modules\AcademicCore\Http\Controllers\StudentRiskController;
use Modules\AcademicCore\Http\Controllers\StudentTimelineController;

/*
 * Brothers & sisters (family fee statement), the early-warning "at risk" list and a student's
 * timeline. Loaded from routes/web.php, so it already sits inside the `web` middleware group.
 * The literal segments (family, timeline) come after the student id, so none of these can be
 * read as the `students/{student}` profile route.
 */
Route::middleware('auth')->prefix('academic')->name('academic.')->group(function () {
    // Family fee statement: every child of the same guardian, what each owes, the family total.
    Route::get('students/{student}/family', [StudentFamilyController::class, 'show'])->name('students.family');
    Route::get('students/{student}/family/print', [StudentFamilyController::class, 'print'])->name('students.family.print');

    // Student timeline: everything that happened, newest first (+ a printable / PDF history sheet).
    Route::get('students/{student}/timeline', [StudentTimelineController::class, 'show'])->name('students.timeline');
    Route::get('students/{student}/timeline/print', [StudentTimelineController::class, 'print'])->name('students.timeline.print');

    // Early warning: school-wide at-risk students, and the thresholds behind the flags.
    Route::get('risk', [StudentRiskController::class, 'index'])->name('risk.index');
    Route::get('risk/print', [StudentRiskController::class, 'print'])->name('risk.print');
    Route::get('risk/export/{format}', [StudentRiskController::class, 'export'])->name('risk.export');
    Route::get('risk/settings', [StudentRiskController::class, 'settings'])->name('risk.settings');
    Route::put('risk/settings', [StudentRiskController::class, 'updateSettings'])->name('risk.settings.update');
    Route::post('risk/settings/reset', [StudentRiskController::class, 'resetSettings'])->name('risk.settings.reset');
});
