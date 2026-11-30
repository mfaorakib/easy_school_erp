<?php

use Illuminate\Support\Facades\Route;
use Modules\Examination\Http\Controllers\BoardRegistrationController;
use Modules\Examination\Http\Controllers\ExamController;
use Modules\Examination\Http\Controllers\ExamScheduleController;
use Modules\Examination\Http\Controllers\ExamTypeController;
use Modules\Examination\Http\Controllers\GradeScaleController;
use Modules\Examination\Http\Controllers\MarksController;
use Modules\Examination\Http\Controllers\ProgressReportController;
use Modules\Examination\Http\Controllers\ResultController;
use Modules\Examination\Http\Controllers\SeatPlanController;
use Modules\Examination\Http\Controllers\TabulationSheetController;

Route::middleware('auth')->prefix('exam')->name('exam.')->group(function () {
    Route::resource('types', ExamTypeController::class)->except('show')->parameters(['types' => 'type']);
    Route::resource('exams', ExamController::class)->except('show')->parameters(['exams' => 'exam']);
    Route::resource('grades', GradeScaleController::class)->except('show')->parameters(['grades' => 'grade']);

    Route::get('schedules', [ExamScheduleController::class, 'index'])->name('schedules.index');
    Route::post('schedules', [ExamScheduleController::class, 'store'])->name('schedules.store');

    Route::get('marks', [MarksController::class, 'index'])->name('marks.index');
    Route::post('marks', [MarksController::class, 'store'])->name('marks.store');

    Route::get('results', [ResultController::class, 'index'])->name('results.index');
    Route::post('results/compute', [ResultController::class, 'compute'])->name('results.compute');

    // Progress report (report card) — one student's subject-wise result, print-friendly.
    Route::get('{exam}/progress-report/{result}', [ProgressReportController::class, 'show'])
        ->whereNumber(['exam', 'result'])->name('progressReport.show');

    // Tabulation sheet — the whole class/section x subject grid, print-friendly.
    Route::get('tabulation-sheet', [TabulationSheetController::class, 'index'])->name('tabulationSheet.index');

    /*
     * Public board examinations (SSC/JSC/HSC...): candidate registration, the
     * data sheet a board asks for, and the GPA-5 transcript. The GPA itself is
     * whatever ExamResultService already computed — see BoardService.
     */
    Route::get('board', [BoardRegistrationController::class, 'index'])->name('board.index');
    Route::post('board/register-class', [BoardRegistrationController::class, 'registerClass'])->name('board.registerClass');
    Route::put('board/{registration}', [BoardRegistrationController::class, 'update'])->name('board.update');
    Route::delete('board/{registration}', [BoardRegistrationController::class, 'destroy'])->name('board.destroy');
    Route::get('board/export/{format}', [BoardRegistrationController::class, 'export'])->name('board.export');
    Route::get('board/transcript/{student}', [BoardRegistrationController::class, 'transcript'])->name('board.transcript');
    Route::get('tabulation-sheet/{exam}/{classId}/{sectionId}', [TabulationSheetController::class, 'show'])
        ->whereNumber(['exam', 'classId', 'sectionId'])->name('tabulationSheet.show');

    // Seat plan (Agent A)
    Route::get('seat-plan', [SeatPlanController::class, 'index'])->name('seat_plan.index');
    Route::post('seat-plan', [SeatPlanController::class, 'generate'])->name('seat_plan.generate');
    Route::get('seat-plan/{exam}', [SeatPlanController::class, 'show'])->name('seat_plan.show');
    Route::delete('seat-plan/{exam}', [SeatPlanController::class, 'destroy'])->name('seat_plan.destroy');
});
