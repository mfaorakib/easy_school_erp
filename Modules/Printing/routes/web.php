<?php

use Illuminate\Support\Facades\Route;
use Modules\Printing\Http\Controllers\AdmitCardController;
use Modules\Printing\Http\Controllers\ExamRoutineController;
use Modules\Printing\Http\Controllers\InvoiceController;
use Modules\Printing\Http\Controllers\MarksheetController;
use Modules\Printing\Http\Controllers\PrintCenterController;
use Modules\Printing\Http\Controllers\ProgressCardController;
use Modules\Printing\Http\Controllers\SeatPlanPrintController;
use Modules\Printing\Http\Controllers\TabulationController;

Route::middleware('auth')->prefix('printing')->name('printing.')->group(function () {
    Route::get('/', [PrintCenterController::class, 'index'])->name('index');

    // Marksheet (Agent A)
    Route::get('marksheet', [MarksheetController::class, 'index'])->name('marksheet');
    Route::post('marksheet', [MarksheetController::class, 'generate'])->name('marksheet.generate');

    // Tabulation (Agent B)
    Route::get('tabulation', [TabulationController::class, 'index'])->name('tabulation');
    Route::post('tabulation', [TabulationController::class, 'generate'])->name('tabulation.generate');

    // Progress card (Agent C)
    Route::get('progress-card', [ProgressCardController::class, 'index'])->name('progress');
    Route::post('progress-card', [ProgressCardController::class, 'generate'])->name('progress.generate');

    // Fee statement / invoice (Agent D)
    Route::get('invoice', [InvoiceController::class, 'index'])->name('invoice');
    Route::post('invoice', [InvoiceController::class, 'generate'])->name('invoice.generate');

    // Exam routine (dates/times/duration/practical) for the notice board
    Route::get('routine', [ExamRoutineController::class, 'index'])->name('routine');
    Route::post('routine', [ExamRoutineController::class, 'generate'])->name('routine.generate');

    // Exam admit cards (pick exam + class/section, tick students or the whole section)
    Route::get('admit-card', [AdmitCardController::class, 'index'])->name('admit_card');
    Route::post('admit-card', [AdmitCardController::class, 'generate'])->name('admit_card.generate');

    // Exam seat plan (Agent B)
    Route::get('seat-plan', [SeatPlanPrintController::class, 'index'])->name('seat_plan');
    Route::get('seat-plan/{exam}/room/{classroom}', [SeatPlanPrintController::class, 'room'])->name('seat_plan.room');
    Route::get('seat-plan/{exam}/all', [SeatPlanPrintController::class, 'all'])->name('seat_plan.all');
});

// ---------------------------------------------------------------------------------------------
// Printing P2 - list-style documents (lang group `p2`). Each: a GET form + a POST `.generate`
// sibling; add ?format=pdf to the POST for a PDF.
// ---------------------------------------------------------------------------------------------
Route::middleware('auth')->prefix('printing')->name('printing.')->group(function () {
    Route::get('student-list', [\Modules\Printing\Http\Controllers\RosterController::class, 'index'])->name('roster');
    Route::post('student-list', [\Modules\Printing\Http\Controllers\RosterController::class, 'generate'])->name('roster.generate');

    Route::get('attendance-sheet', [\Modules\Printing\Http\Controllers\AttendanceSheetController::class, 'index'])->name('attendance_sheet');
    Route::post('attendance-sheet', [\Modules\Printing\Http\Controllers\AttendanceSheetController::class, 'generate'])->name('attendance_sheet.generate');

    Route::get('class-routine', [\Modules\Printing\Http\Controllers\ClassRoutineController::class, 'index'])->name('class_routine');
    Route::post('class-routine', [\Modules\Printing\Http\Controllers\ClassRoutineController::class, 'generate'])->name('class_routine.generate');

    Route::get('teacher-routine', [\Modules\Printing\Http\Controllers\TeacherRoutineController::class, 'index'])->name('teacher_routine');
    Route::post('teacher-routine', [\Modules\Printing\Http\Controllers\TeacherRoutineController::class, 'generate'])->name('teacher_routine.generate');

    Route::get('due-notices', [\Modules\Printing\Http\Controllers\DueNoticeController::class, 'index'])->name('due_notices');
    Route::post('due-notices', [\Modules\Printing\Http\Controllers\DueNoticeController::class, 'generate'])->name('due_notices.generate');

    Route::get('staff-directory', [\Modules\Printing\Http\Controllers\StaffDirectoryController::class, 'index'])->name('staff_directory');
    Route::post('staff-directory', [\Modules\Printing\Http\Controllers\StaffDirectoryController::class, 'generate'])->name('staff_directory.generate');
});
