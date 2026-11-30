<?php

use Illuminate\Support\Facades\Route;
use Modules\Foundation\Http\Controllers\AcademicYearController;

// Settings and base setups are still exposed through other modules' own
// controllers/services — only Academic Year setup lives here, since it's
// Foundation's own model with no natural home elsewhere.
Route::middleware('auth')->prefix('foundation')->name('foundation.')->group(function () {
    Route::get('academic-years', [AcademicYearController::class, 'index'])->name('academic-years.index');
    Route::get('academic-years/create', [AcademicYearController::class, 'create'])->name('academic-years.create');
    Route::post('academic-years', [AcademicYearController::class, 'store'])->name('academic-years.store');
    Route::post('academic-years/{academicYear}/activate', [AcademicYearController::class, 'activate'])->name('academic-years.activate');
    Route::post('academic-years/{academicYear}/copy-structure', [AcademicYearController::class, 'copyStructure'])->name('academic-years.copy-structure');
});
