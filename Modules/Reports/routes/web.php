<?php

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\Controllers\AttendanceReportController;
use Modules\Reports\Http\Controllers\ExamReportController;
use Modules\Reports\Http\Controllers\FeeReportController;
use Modules\Reports\Http\Controllers\StudentReportController;
use Modules\Reports\Http\Controllers\WalletReportController;

Route::middleware('auth')->prefix('reports')->name('reports.')->group(function () {
    // --- People (Agent A) ---
    Route::get('students', [StudentReportController::class, 'students'])->name('students');
    Route::get('students/export/{format}', [StudentReportController::class, 'exportStudents'])->name('students.export');
    Route::get('guardians', [StudentReportController::class, 'guardians'])->name('guardians');
    Route::get('guardians/export/{format}', [StudentReportController::class, 'exportGuardians'])->name('guardians.export');
    Route::get('attendance', [AttendanceReportController::class, 'index'])->name('attendance');
    Route::get('attendance/export/{format}', [AttendanceReportController::class, 'export'])->name('attendance.export');

    // --- Financial (Agent B) ---
    Route::get('fees-collection', [FeeReportController::class, 'collection'])->name('fees.collection');
    Route::get('fees-collection/export/{format}', [FeeReportController::class, 'exportCollection'])->name('fees.collection.export');
    Route::get('fees-due', [FeeReportController::class, 'due'])->name('fees.due');
    Route::get('fees-due/export/{format}', [FeeReportController::class, 'exportDue'])->name('fees.due.export');
    Route::get('wallet', [WalletReportController::class, 'index'])->name('wallet');
    Route::get('wallet/export/{format}', [WalletReportController::class, 'export'])->name('wallet.export');

    // --- Academic (Agent C) ---
    Route::get('exam-results', [ExamReportController::class, 'results'])->name('exam.results');
    Route::get('exam-results/export/{format}', [ExamReportController::class, 'exportResults'])->name('exam.results.export');
    Route::get('merit-list', [ExamReportController::class, 'merit'])->name('exam.merit');
    Route::get('merit-list/export/{format}', [ExamReportController::class, 'exportMerit'])->name('exam.merit.export');
});
