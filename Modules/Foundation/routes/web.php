<?php

use Illuminate\Support\Facades\Route;
use Modules\Foundation\Http\Controllers\AcademicYearController;

// Settings and base setups are still exposed through other modules' own
// controllers/services — only Academic Year setup lives here, since it's
// Foundation's own model with no natural home elsewhere.
Route::middleware('auth')->prefix('foundation')->name('foundation.')->group(function () {
    // Extra actions first, then the trash routes, then the resource (so "bulk" is not read as an id).
    Route::post('academic-years/{academicYear}/activate', [AcademicYearController::class, 'activate'])->name('academic-years.activate');
    Route::post('academic-years/{academicYear}/copy-structure', [AcademicYearController::class, 'copyStructure'])->name('academic-years.copy-structure');

    Route::trashRoutes('academic-years', AcademicYearController::class, 'academic-years');
    Route::resource('academic-years', AcademicYearController::class)->parameters(['academic-years' => 'academicYear']);
});
